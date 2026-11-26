<?php

declare(strict_types=1);

namespace App\Banking;

use App\Contracts\BankingProvider;
use App\Security\CredentialService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\RequestOptions;

/**
 * Provider Caixa Econômica Federal via WebService SIGCB SOAP/XML.
 *
 * Autenticação SHA-256 por requisição (sem OAuth2).
 * Credenciais em bank_api_credentials:
 *   client_id_enc     = codigo_beneficiario (7 dígitos, do convênio Caixa)
 *   client_secret_enc = CNPJ do beneficiário/sindicato (14 dígitos)
 *
 * Endpoints SIBAR:
 *   Manutenção: https://barramento.caixa.gov.br/sibar/ManutencaoCobrancaBancaria/Boleto/Externo
 *   Consulta:   https://barramento.caixa.gov.br/sibar/ConsultaCobrancaBancaria/Boleto
 *
 * Namespace SOAP — verificar contra WSDL em homologação se respostas retornarem falha de parse.
 */
final class CaixaSigcbProvider implements BankingProvider
{
    public const LAYOUT = BankProviderRegistry::LAYOUT_CAIXA_SIGCB;

    private const URL_MANUTENCAO  = 'https://barramento.caixa.gov.br/sibar/ManutencaoCobrancaBancaria/Boleto/Externo';
    private const URL_CONSULTA    = 'https://barramento.caixa.gov.br/sibar/ConsultaCobrancaBancaria/Boleto';
    private const NS_SIBAR        = 'http://caixa.gov.br/sibar';
    private const NS_MANUT        = 'http://caixa.gov.br/sibar/manutencao_cobranca_bancaria/boleto/externo';
    private const NS_CONSULTA     = 'http://caixa.gov.br/sibar/consulta_cobranca_bancaria/boleto';
    private const USUARIO_SERVICO = 'SGCBS02P';
    private const SISTEMA_ORIGEM  = 'SIGCB';

    /** @var array<string, mixed> */
    private array $credentials;
    private CredentialService $credService;
    private ApiLogger $apiLogger;

    /** @param array<string, mixed> $credentials Row from bank_api_credentials */
    public function __construct(array $credentials)
    {
        $this->credentials = (new ProviderCertificateResolver())
            ->applyPartnerFallback($credentials, BankProviderRegistry::PROVIDER_CAIXA_SIGCB);
        $this->credService = new CredentialService();
        $this->apiLogger   = new ApiLogger();
    }

    public function layout(): string
    {
        return self::LAYOUT;
    }

    public function supportsApiRegistration(): bool
    {
        return true;
    }

    // --- CNAB methods (não suportados; use CaixaCnabProvider) ---

    public function validateRemittanceAccount(array $account): void
    {
        throw new \BadMethodCallException('CaixaSigcbProvider não gera remessa CNAB. Use CaixaCnabProvider.');
    }

    public function buildRemittance(array $account, array $items, int $batchNumber, string $generatedAt): string
    {
        throw new \BadMethodCallException('CaixaSigcbProvider não gera remessa CNAB. Use CaixaCnabProvider.');
    }

    public function parseReturn(string $content): array
    {
        throw new \BadMethodCallException('CaixaSigcbProvider não processa retorno CNAB. Use CaixaCnabProvider.');
    }

    public function validateInstructionAccount(array $account): void
    {
        // instrução de baixa é feita via cancelBoleto() neste provider
    }

    public function buildInstruction(array $account, array $items, int $batchNumber, string $generatedAt): string
    {
        throw new \BadMethodCallException('CaixaSigcbProvider não gera instrução CNAB. Use cancelBoleto().');
    }

    // --- API methods ---

    public function registerBoleto(array $account, array $boleto): array
    {
        $codBenef  = $this->codigoBeneficiario();
        $cnpjBenef = $this->cnpjBeneficiario();
        $bolepix   = !empty($boleto['bolepix_enabled']);
        $versao    = $bolepix ? '3.2' : '3.0';
        $dueDate   = (string) ($boleto['due_date'] ?? '');
        $valor     = (string) ($boleto['amount_original'] ?? '0');

        // NOSSO_NUMERO=0 → banco gera; nosso_numero no hash = 17 zeros, data e valor reais (spec §4.3)
        $auth = $this->calcAutenticacao($codBenef, '00000000000000000', $this->toHashDate($dueDate), $this->formatValorHash($valor), $cnpjBenef);
        $xml  = $this->buildIncluiEnvelope($versao, $auth, $codBenef, $boleto, $bolepix);

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $boletoId  = (int) ($boleto['id'] ?? 0) ?: null;
        $logReq    = ['op' => 'INCLUI_BOLETO', 'due_date' => $dueDate, 'bolepix' => $bolepix];

        $start = hrtime(true);
        try {
            $dados  = $this->postSoap(self::URL_MANUTENCAO, $xml, 'registerBoleto', 'INCLUI_BOLETO');
            $ms     = (int) ((hrtime(true) - $start) / 1e6);
            $titulo = $dados['INCLUI_BOLETO'] ?? [];

            $result = [
                'nosso_numero'    => (string) ($titulo['NOSSO_NUMERO'] ?? ''),
                'linha_digitavel' => (string) ($titulo['LINHA_DIGITAVEL'] ?? ''),
                'codigo_barras'   => (string) ($titulo['CODIGO_BARRAS'] ?? ''),
            ];

            if ($bolepix && ($titulo['QRCODE'] ?? '') !== '') {
                $qrCodeUrl = trim((string) ($titulo['URL_QRCODE'] ?? ''));
                $result['pix_copy_paste']  = (string) $titulo['QRCODE'];
                $result['pix_qr_code']     = $qrCodeUrl;
                $result['pix_location_id'] = $qrCodeUrl;
                $result['pix_status']      = 'active';
            }

            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $logReq, $result, 200, $ms, true);
            return $result;
        } catch (BankingApiException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $logReq, null, $e->getHttpStatus(), $ms, false, $e->getTechnicalMessage());
            throw $e;
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $logReq, null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'registerBoleto', $code, $body, 'A Caixa recusou o registro do boleto.', $e);
        } catch (ServerException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $logReq, null, $code, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'registerBoleto', $code, $e->getMessage(), 'Indisponibilidade temporária na Caixa.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $logReq, null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'registerBoleto', 0, $e->getMessage(), 'Não foi possível conectar à Caixa.', $e);
        }
    }

    public function cancelBoleto(array $account, string $nossoNumero): void
    {
        $codBenef  = $this->codigoBeneficiario();
        $cnpjBenef = $this->cnpjBeneficiario();
        $auth      = $this->calcAutenticacao($codBenef, str_pad($nossoNumero, 17, '0', STR_PAD_LEFT), '00000000', '000000000000000', $cnpjBenef);
        $xml       = $this->buildBaixaEnvelope($auth, $codBenef, $nossoNumero);

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $logReq    = ['op' => 'BAIXA_BOLETO', 'nosso_numero' => $nossoNumero];

        $start = hrtime(true);
        try {
            $this->postSoap(self::URL_MANUTENCAO, $xml, 'cancelBoleto', 'BAIXA_BOLETO');
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, $logReq, null, 200, $ms, true);
        } catch (BankingApiException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, $logReq, null, $e->getHttpStatus(), $ms, false, $e->getTechnicalMessage());
            throw $e;
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, $logReq, null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'cancelBoleto', $code, $body, 'A Caixa recusou a baixa do boleto.', $e);
        } catch (ServerException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, $logReq, null, $code, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'cancelBoleto', $code, $e->getMessage(), 'Indisponibilidade temporária na Caixa.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, $logReq, null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'cancelBoleto', 0, $e->getMessage(), 'Não foi possível conectar à Caixa.', $e);
        }
    }

    public function queryBoletoStatus(array $account, string $nossoNumero): array
    {
        $codBenef  = $this->codigoBeneficiario();
        $cnpjBenef = $this->cnpjBeneficiario();
        $auth      = $this->calcAutenticacao($codBenef, str_pad($nossoNumero, 17, '0', STR_PAD_LEFT), '00000000', '000000000000000', $cnpjBenef);
        $xml       = $this->buildConsultaEnvelope($auth, $codBenef, $nossoNumero);

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $logReq    = ['op' => 'CONSULTA_BOLETO', 'nosso_numero' => $nossoNumero];

        $start = hrtime(true);
        try {
            $dados     = $this->postSoap(self::URL_CONSULTA, $xml, 'queryBoletoStatus');
            $ms        = (int) ((hrtime(true) - $start) / 1e6);
            $titulo    = $dados['CONSULTA_BOLETO']['TITULO'] ?? [];
            $statusMsg = (string) ($dados['CONTROLE_NEGOCIAL']['MENSAGENS']['RETORNO'] ?? '');
            $titulo['_status_text'] = $statusMsg;
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, $logReq, $titulo, 200, $ms, true);
            return $titulo;
        } catch (BankingApiException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, $logReq, null, $e->getHttpStatus(), $ms, false, $e->getTechnicalMessage());
            throw $e;
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, $logReq, null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'queryBoletoStatus', $code, $body, 'A Caixa recusou a consulta do boleto.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, $logReq, null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'queryBoletoStatus', 0, $e->getMessage(), 'Não foi possível conectar à Caixa.', $e);
        }
    }

    public function parseBoletoStatus(array $bankResponse): string
    {
        $status = strtoupper(trim((string) ($bankResponse['_status_text'] ?? '')));
        return match (true) {
            str_contains($status, 'LIQUIDADO'), str_contains($status, 'PAGO') => 'paid',
            str_contains($status, 'BAIXA')                                    => 'cancelled',
            $status === 'EM ABERTO',
            str_contains($status, 'ABERTO'),
            str_contains($status, 'CARTORIO'),
            str_contains($status, 'PROTESTO')                                 => 'open',
            default                                                            => 'unknown',
        };
    }

    public function testConnection(): void
    {
        $codBenef = $this->codigoBeneficiario();
        if ($codBenef === '' || ltrim($codBenef, '0') === '') {
            throw new BankingApiException(
                'Código do beneficiário Caixa não configurado.',
                0,
                null,
                'client_id_enc vazio ou inválido',
                self::LAYOUT,
                'testConnection'
            );
        }

        // CONSULTA_BOLETO com nosso_numero dummy para verificar conectividade e credenciais.
        // Erros de negócio SIGCB (prefixo "SIGCB COD_RETORNO=") confirmam que o SIBAR está acessível.
        // Tudo o que não for erro de negócio SIGCB (erros de rede, SIBAR-level, auth) é re-lançado.
        try {
            $this->queryBoletoStatus(['tenant_id' => 0, 'id' => 0], '14000000000000001');
        } catch (BankingApiException $e) {
            $isSigcbBusinessError = str_starts_with($e->getTechnicalMessage(), 'SIGCB COD_RETORNO=');
            if (!$isSigcbBusinessError) {
                throw new BankingApiException(
                    'Não foi possível conectar à Caixa ou credenciais rejeitadas pelo SIBAR.',
                    $e->getHttpStatus(),
                    $e,
                    $e->getTechnicalMessage(),
                    self::LAYOUT,
                    'testConnection'
                );
            }
            // Erro de negócio SIGCB (boleto não encontrado, etc.) → SIBAR acessível, credenciais OK.
        }
    }

    public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void
    {
        // Caixa SIGCB exige o VALOR registrado na hash de ALTERA_BOLETO.
        // Interface não fornece o valor original, então consultamos antes de alterar.
        $statusData = $this->queryBoletoStatus($account, $nossoNumero);
        $valor      = (string) ($statusData['VALOR'] ?? '0');

        $codBenef  = $this->codigoBeneficiario();
        $cnpjBenef = $this->cnpjBeneficiario();
        $auth      = $this->calcAutenticacao(
            $codBenef,
            str_pad($nossoNumero, 17, '0', STR_PAD_LEFT),
            $this->toHashDate($newDueDate),
            $this->formatValorHash($valor),
            $cnpjBenef
        );
        $xml = $this->buildAlteraEnvelope($auth, $codBenef, $nossoNumero, $newDueDate);

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $logReq    = ['op' => 'ALTERA_BOLETO', 'nosso_numero' => $nossoNumero, 'new_due_date' => $newDueDate];

        $start = hrtime(true);
        try {
            $this->postSoap(self::URL_MANUTENCAO, $xml, 'alterarVencimento', 'ALTERA_BOLETO');
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null, $logReq, null, 200, $ms, true);
        } catch (BankingApiException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null, $logReq, null, $e->getHttpStatus(), $ms, false, $e->getTechnicalMessage());
            throw $e;
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null, $logReq, null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'alterarVencimento', $code, $body, 'A Caixa recusou a alteração de vencimento.', $e);
        } catch (ServerException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null, $logReq, null, $code, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'alterarVencimento', $code, $e->getMessage(), 'Indisponibilidade temporária na Caixa.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null, $logReq, null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'alterarVencimento', 0, $e->getMessage(), 'Não foi possível conectar à Caixa.', $e);
        }
    }

    // --- Private: envelope builders ---

    private function buildIncluiEnvelope(string $versao, string $auth, string $codBenef, array $boleto, bool $bolepix): string
    {
        $header = $this->buildHeader('INCLUI_BOLETO', $versao, $auth);

        $document = $this->payerDocument($boleto);
        $nome    = htmlspecialchars($this->sanitize((string) ($boleto['razao_social'] ?? ($boleto['name'] ?? ''))), ENT_XML1);
        $numDoc  = str_pad(substr(preg_replace('/\D/', '', (string) ($boleto['protocol'] ?? '0')) ?? '0', 0, 11), 11, '0', STR_PAD_LEFT);
        $due     = htmlspecialchars((string) ($boleto['due_date'] ?? ''), ENT_XML1);
        $val     = number_format((float) ($boleto['amount_original'] ?? 0), 2, '.', '');

        $pagId = $document['type'] === 'cnpj'
            ? "<CNPJ>{$document['value']}</CNPJ><RAZAO_SOCIAL>{$nome}</RAZAO_SOCIAL>"
            : "<CPF>{$document['value']}</CPF><NOME>{$nome}</NOME>";

        $tipoTag = $bolepix ? '<TIPO>HIBRIDO</TIPO>' : '';
        $nsExt   = self::NS_MANUT;
        $nsSib   = self::NS_SIBAR;

        return <<<SOAP
        <?xml version="1.0" encoding="UTF-8"?>
        <soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ext="{$nsExt}" xmlns:sib="{$nsSib}">
          <soapenv:Header/>
          <soapenv:Body>
            <ext:SERVICO_ENTRADA>
              {$header}
              <DADOS>
                <INCLUI_BOLETO>
                  <CODIGO_BENEFICIARIO>{$codBenef}</CODIGO_BENEFICIARIO>
                  <TITULO>
                    <NOSSO_NUMERO>0</NOSSO_NUMERO>
                    {$tipoTag}
                    <NUMERO_DOCUMENTO>{$numDoc}</NUMERO_DOCUMENTO>
                    <DATA_VENCIMENTO>{$due}</DATA_VENCIMENTO>
                    <VALOR>{$val}</VALOR>
                    <TIPO_ESPECIE>01</TIPO_ESPECIE>
                    <FLAG_ACEITE>N</FLAG_ACEITE>
                    <JUROS_MORA><TIPO>ISENTO</TIPO><VALOR>0.00</VALOR></JUROS_MORA>
                    <POS_VENCIMENTO>
                      <ACAO>DEVOLVER</ACAO>
                      <NUMERO_DIAS>030</NUMERO_DIAS>
                    </POS_VENCIMENTO>
                    <CODIGO_MOEDA>09</CODIGO_MOEDA>
                    <PAGADOR>{$pagId}</PAGADOR>
                  </TITULO>
                </INCLUI_BOLETO>
              </DADOS>
            </ext:SERVICO_ENTRADA>
          </soapenv:Body>
        </soapenv:Envelope>
        SOAP;
    }

    private function buildBaixaEnvelope(string $auth, string $codBenef, string $nossoNumero): string
    {
        $header = $this->buildHeader('BAIXA_BOLETO', '3.0', $auth);
        $nn     = str_pad($nossoNumero, 17, '0', STR_PAD_LEFT);
        $nsExt  = self::NS_MANUT;
        $nsSib  = self::NS_SIBAR;

        return <<<SOAP
        <?xml version="1.0" encoding="UTF-8"?>
        <soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ext="{$nsExt}" xmlns:sib="{$nsSib}">
          <soapenv:Header/>
          <soapenv:Body>
            <ext:SERVICO_ENTRADA>
              {$header}
              <DADOS>
                <BAIXA_BOLETO>
                  <CODIGO_BENEFICIARIO>{$codBenef}</CODIGO_BENEFICIARIO>
                  <NOSSO_NUMERO>{$nn}</NOSSO_NUMERO>
                </BAIXA_BOLETO>
              </DADOS>
            </ext:SERVICO_ENTRADA>
          </soapenv:Body>
        </soapenv:Envelope>
        SOAP;
    }

    private function buildConsultaEnvelope(string $auth, string $codBenef, string $nossoNumero): string
    {
        $header = $this->buildHeader('CONSULTA_BOLETO', '5.2', $auth);
        $nn     = str_pad($nossoNumero, 17, '0', STR_PAD_LEFT);
        $nsCon  = self::NS_CONSULTA;
        $nsSib  = self::NS_SIBAR;

        return <<<SOAP
        <?xml version="1.0" encoding="UTF-8"?>
        <soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:con="{$nsCon}" xmlns:sib="{$nsSib}">
          <soapenv:Header/>
          <soapenv:Body>
            <con:SERVICO_ENTRADA>
              {$header}
              <DADOS>
                <CONSULTA_BOLETO>
                  <CODIGO_BENEFICIARIO>{$codBenef}</CODIGO_BENEFICIARIO>
                  <NOSSO_NUMERO>{$nn}</NOSSO_NUMERO>
                </CONSULTA_BOLETO>
              </DADOS>
            </con:SERVICO_ENTRADA>
          </soapenv:Body>
        </soapenv:Envelope>
        SOAP;
    }

    private function buildAlteraEnvelope(string $auth, string $codBenef, string $nossoNumero, string $newDueDate): string
    {
        $header = $this->buildHeader('ALTERA_BOLETO', '3.0', $auth);
        $nn     = str_pad($nossoNumero, 17, '0', STR_PAD_LEFT);
        $due    = htmlspecialchars($newDueDate, ENT_XML1);
        $nsExt  = self::NS_MANUT;
        $nsSib  = self::NS_SIBAR;

        return <<<SOAP
        <?xml version="1.0" encoding="UTF-8"?>
        <soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ext="{$nsExt}" xmlns:sib="{$nsSib}">
          <soapenv:Header/>
          <soapenv:Body>
            <ext:SERVICO_ENTRADA>
              {$header}
              <DADOS>
                <ALTERA_BOLETO>
                  <CODIGO_BENEFICIARIO>{$codBenef}</CODIGO_BENEFICIARIO>
                  <TITULO>
                    <NOSSO_NUMERO>{$nn}</NOSSO_NUMERO>
                    <DATA_VENCIMENTO>{$due}</DATA_VENCIMENTO>
                  </TITULO>
                </ALTERA_BOLETO>
              </DADOS>
            </ext:SERVICO_ENTRADA>
          </soapenv:Body>
        </soapenv:Envelope>
        SOAP;
    }

    private function buildHeader(string $operation, string $versao, string $auth): string
    {
        $usuario  = self::USUARIO_SERVICO;
        $sistema  = self::SISTEMA_ORIGEM;
        $dataHora = date('YmdHis');

        return <<<XML
        <sib:HEADER>
          <VERSAO>{$versao}</VERSAO>
          <AUTENTICACAO>{$auth}</AUTENTICACAO>
          <USUARIO_SERVICO>{$usuario}</USUARIO_SERVICO>
          <OPERACAO>{$operation}</OPERACAO>
          <SISTEMA_ORIGEM>{$sistema}</SISTEMA_ORIGEM>
          <DATA_HORA>{$dataHora}</DATA_HORA>
        </sib:HEADER>
        XML;
    }

    // --- Private: HTTP transport ---

    /**
     * POST SOAP envelope and return the parsed DADOS array.
     *
     * $soapAction: the SOAP operation name for routing in the SIBAR/WSO2 barramento.
     * The manutenção endpoint has multiple operations (INCLUI/BAIXA/ALTERA); WSO2 needs
     * the SOAPAction to route to the right one. The consulta endpoint has only one operation
     * and accepts an empty SOAPAction.
     *
     * SIBAR may return HTTP 500 with a SOAP Fault body — we try to parse it before re-throwing.
     *
     * @return array<string, mixed>
     */
    private function postSoap(string $url, string $xml, string $operation, string $soapAction = ''): array
    {
        $client = new Client($this->httpClientOptions());
        try {
            $response = $client->post($url, [
                RequestOptions::HEADERS => [
                    'Content-Type' => 'text/xml; charset=UTF-8',
                    'SOAPAction'   => $soapAction,
                ],
                RequestOptions::BODY => $xml,
            ]);
        } catch (ServerException $e) {
            $body = (string) $e->getResponse()->getBody();
            if ($body !== '') {
                return $this->parseSoapDados($body, $operation);
            }
            throw $e;
        }

        $body = (string) $response->getBody();
        return $this->parseSoapDados($body, $operation);
    }

    /**
     * Parse SOAP response and return DADOS as array.
     * Throws BankingApiException for SIBAR-level or SIGCB business-level errors.
     *
     * @return array<string, mixed>
     */
    private function parseSoapDados(string $rawXml, string $operation): array
    {
        // Strip namespace prefixes so SimpleXML navigates without namespace registration
        $xml = preg_replace('/\s+xmlns(?::[A-Za-z_][A-Za-z0-9_]*)?="[^"]*"/', '', $rawXml) ?? $rawXml;
        $xml = preg_replace('/(<\/?)[A-Za-z_][A-Za-z0-9_]*:/', '$1', $xml) ?? $xml;

        libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        if ($doc === false) {
            throw new BankingApiException(
                "Resposta SOAP inválida da Caixa ({$operation}).",
                0,
                null,
                'XML malformado na resposta do SIBAR',
                self::LAYOUT,
                $operation
            );
        }

        // $doc = Envelope; navigate to Body's first child (the response operation element)
        $responseEl = null;
        foreach ($doc->Body->children() as $child) {
            $responseEl = $child;
            break;
        }

        if ($responseEl === null) {
            throw new BankingApiException(
                "Resposta SOAP sem body ({$operation}).",
                0,
                null,
                'SOAP Body vazio na resposta do SIBAR',
                self::LAYOUT,
                $operation
            );
        }

        // Outer COD_RETORNO (nível SIBAR): "00" = ok
        $outerCod = (string) ($responseEl->COD_RETORNO ?? '');
        if ($outerCod !== '' && $outerCod !== '00') {
            $msg = (string) ($responseEl->MSG_RETORNO ?? "Erro SIBAR {$outerCod}");
            throw $this->businessException('SIBAR', $outerCod, $msg, $operation);
        }

        $dados = $responseEl->DADOS ?? null;
        if ($dados === null) {
            $elName  = (string) $responseEl->getName();
            $faultStr = (string) ($responseEl->faultstring ?? '');
            $faultCod = (string) ($responseEl->faultcode ?? '');
            $detCod   = (string) ($responseEl->detail->COD_RETORNO ?? '');
            $detMsg   = (string) ($responseEl->detail->MSG_RETORNO ?? '');
            $techMsg  = "SOAP element={$elName}; faultcode={$faultCod}; faultstring={$faultStr}; detail.COD={$detCod}; detail.MSG={$detMsg}";
            $userMsg  = ($faultStr !== '' || $detMsg !== '')
                ? trim("{$detMsg} {$faultStr}")
                : "Resposta da Caixa sem DADOS ({$operation}).";
            throw new BankingApiException(
                $userMsg,
                0,
                null,
                $techMsg,
                self::LAYOUT,
                $operation
            );
        }

        // Inner COD_RETORNO (nível SIGCB negócio): "0" = ok
        $innerCod = (string) ($dados->CONTROLE_NEGOCIAL->COD_RETORNO ?? '');
        if ($innerCod !== '' && $innerCod !== '0') {
            $msg = (string) ($dados->CONTROLE_NEGOCIAL->MENSAGENS->RETORNO ?? "Erro SIGCB {$innerCod}");
            throw $this->businessException('SIGCB', $innerCod, $msg, $operation);
        }

        return $this->xmlToArray($dados);
    }

    // --- Private: credential helpers ---

    private function codigoBeneficiario(): string
    {
        $raw = $this->credService->decrypt((string) ($this->credentials['client_id_enc'] ?? ''));
        return str_pad(preg_replace('/\D/', '', $raw) ?? '', 7, '0', STR_PAD_LEFT);
    }

    private function cnpjBeneficiario(): string
    {
        $raw = $this->credService->decrypt((string) ($this->credentials['client_secret_enc'] ?? ''));
        return str_pad(preg_replace('/\D/', '', $raw) ?? '', 14, '0', STR_PAD_LEFT);
    }

    /** @return array<string, mixed> */
    private function httpClientOptions(): array
    {
        $options = ['timeout' => 30];

        $certPath = trim((string) ($this->credentials['certificate_path'] ?? ''));
        if ($certPath === '') {
            return $options;
        }

        $basePath = dirname(__DIR__, 2) . '/storage/';
        $certAbs  = $basePath . $certPath;
        $keyAbs   = dirname($certAbs) . '/key.pem';
        $certPasswordEnc = (string) ($this->credentials['certificate_password_enc'] ?? '');
        $certPassword    = '';

        if ($certPasswordEnc !== '') {
            $certPassword = $this->credService->decrypt($certPasswordEnc);
        }

        if (is_file($certAbs) && is_file($keyAbs)) {
            $options[RequestOptions::CERT]    = $certPassword !== '' ? [$certAbs, $certPassword] : $certAbs;
            $options[RequestOptions::SSL_KEY] = $keyAbs;
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $boleto
     * @return array{type:string,value:string}
     */
    private function payerDocument(array $boleto): array
    {
        $cnpj = preg_replace('/\D/', '', (string) ($boleto['cnpj'] ?? '')) ?? '';
        $cpf  = preg_replace('/\D/', '', (string) ($boleto['cpf'] ?? '')) ?? '';

        if (strlen($cnpj) === 14 && !preg_match('/^0{14}$/', $cnpj)) {
            return ['type' => 'cnpj', 'value' => $cnpj];
        }

        if (strlen($cpf) === 11 && !preg_match('/^0{11}$/', $cpf)) {
            return ['type' => 'cpf', 'value' => $cpf];
        }

        throw new BankingApiException(
            'Documento do pagador inválido para registro na Caixa.',
            422,
            null,
            'PAGADOR sem CPF/CNPJ válido para XML SIGCB.',
            self::LAYOUT,
            'registerBoleto',
            'validation',
            null,
            'Revise o CPF/CNPJ do contribuinte antes de registrar o boleto na Caixa.',
            false
        );
    }

    private function businessException(string $level, string $code, string $message, string $operation): BankingApiException
    {
        $technical = "{$level} COD_RETORNO={$code}: {$message}";
        $raw = json_encode(['codigo' => $code, 'mensagem' => $message], JSON_UNESCAPED_UNICODE);
        $translated = BankingApiException::fromBankError(
            self::LAYOUT,
            $operation,
            422,
            is_string($raw) ? $raw : $technical,
            "A Caixa recusou a operação {$operation}."
        );

        return new BankingApiException(
            $translated->getMessage(),
            422,
            null,
            $technical,
            self::LAYOUT,
            $operation,
            $translated->getCategory() ?? 'validation',
            $code,
            $translated->getActionHint() ?? 'Revise os dados do boleto e consulte os logs de integração.',
            false
        );
    }

    // --- Private: hash / format helpers ---

    /**
     * Calcula o campo AUTENTICACAO do SIGCB.
     * String: codBenef(7) + nossoNumero(17) + dtVenc(8:DDMMAAAA) + valor(15) + cnpj(14)
     * Hash: SHA-256 binário → Base64, charset ISO-8859-1.
     */
    private function calcAutenticacao(
        string $codBenef,
        string $nossoNumero,
        string $dtVenc,
        string $valor,
        string $cnpj
    ): string {
        $input = str_pad($codBenef, 7, '0', STR_PAD_LEFT)
               . str_pad($nossoNumero, 17, '0', STR_PAD_LEFT)
               . str_pad($dtVenc, 8, '0', STR_PAD_LEFT)
               . str_pad($valor, 15, '0', STR_PAD_LEFT)
               . str_pad($cnpj, 14, '0', STR_PAD_LEFT);

        $bytes = iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $input);
        if ($bytes === false) {
            $bytes = $input;
        }

        return base64_encode(hash('sha256', $bytes, true));
    }

    /** Converte data ISO (YYYY-MM-DD) para DDMMAAAA usado na hash. */
    private function toHashDate(string $isoDate): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $isoDate, $m)) {
            return '00000000';
        }
        return $m[3] . $m[2] . $m[1];
    }

    /** Converte valor decimal para string de 15 dígitos inteiros (sem ponto) para a hash. */
    private function formatValorHash(string $valor): string
    {
        $cents = (int) round((float) $valor * 100);
        return str_pad((string) $cents, 15, '0', STR_PAD_LEFT);
    }

    /** Remove acentos e caracteres não permitidos pelo SIGCB; converte para maiúsculas. */
    private function sanitize(string $text): string
    {
        $text = iconv('UTF-8', 'ASCII//TRANSLIT', $text) ?: $text;
        $text = preg_replace('/[^A-Za-z0-9 \\/\(\)\*&\'=\-\+\!:\?.<>;_,]/', ' ', $text) ?? $text;
        return strtoupper(trim((string) preg_replace('/\s+/', ' ', $text)));
    }

    /**
     * Converte SimpleXMLElement para array associativo.
     *
     * @return array<string, mixed>
     */
    private function xmlToArray(\SimpleXMLElement $element): array
    {
        $result = [];
        foreach ($element->children() as $key => $child) {
            $k = (string) $key;
            if ($child->count() > 0) {
                $result[$k] = $this->xmlToArray($child);
            } else {
                $result[$k] = (string) $child;
            }
        }
        return $result;
    }
}
