<?php

declare(strict_types=1);

namespace App\Banking;

final class BankApiErrorTranslator
{
    /** @return array{message:string,technical_message:string,category:string,bank_code:?string,action_hint:string,retryable:bool} */
    public static function translate(
        string $provider,
        string $operation,
        int $httpStatus,
        string $rawMessage,
        string $fallback
    ): array {
        $raw = trim($rawMessage);
        $parsed = self::parse($raw);
        $bank = self::bankName($provider);
        $code = self::extractCode($parsed, $raw);
        $bankText = self::extractMessage($parsed, $raw);
        $category = self::category($httpStatus, $raw, $bankText, $code);
        // 401/403 de registerBoleto no Sicoob entra na fila: o provider já renovou
        // o token uma vez antes de lançar. 400/409/422, cancelamento, consulta e
        // oauthToken 401 (credencial recusada; rede continua no HTTP 0) seguem definitivos.
        $registerAuthRejected = $operation === 'registerBoleto'
            && ($httpStatus === 401 || $httpStatus === 403)
            && str_contains(strtolower($provider), 'sicoob');
        $retryable = $httpStatus === 0 || $httpStatus >= 500 || $category === 'processing_window' || $registerAuthRejected;

        [$message, $hint] = self::messageAndHint($bank, $operation, $category, $httpStatus, $bankText, $fallback);

        return [
            'message' => $message,
            'technical_message' => $raw !== '' ? $raw : $fallback,
            'category' => $category,
            'bank_code' => $code,
            'action_hint' => $hint,
            'retryable' => $retryable,
        ];
    }

    /** @return mixed */
    private static function parse(string $raw): mixed
    {
        if ($raw === '') {
            return null;
        }

        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }

        if (preg_match('/(\{.*\}|\[.*\])/s', $raw, $matches) === 1) {
            $json = json_decode($matches[1], true);
            if (is_array($json)) {
                return $json;
            }
        }

        return null;
    }

    private static function bankName(string $provider): string
    {
        $normalized = strtolower($provider);
        if (str_contains($normalized, 'bb')) {
            return 'Banco do Brasil';
        }
        if (str_contains($normalized, 'sicoob')) {
            return 'Sicoob';
        }
        if (str_contains($normalized, 'caixa')) {
            return 'Caixa Econômica Federal';
        }

        return 'Banco';
    }

    /** @param mixed $parsed */
    private static function extractCode(mixed $parsed, string $raw): ?string
    {
        if (is_array($parsed)) {
            foreach (['codigo', 'code', 'error', 'erro', 'codigoErro'] as $key) {
                if (!empty($parsed[$key]) && strtolower((string) $parsed[$key]) !== 'string') {
                    return mb_substr((string) $parsed[$key], 0, 80);
                }
            }

            foreach (['erros', 'errors', 'mensagens', 'resultadoList'] as $listKey) {
                if (!empty($parsed[$listKey]) && is_array($parsed[$listKey])) {
                    foreach ($parsed[$listKey] as $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        foreach (['codigo', 'code', 'error', 'erro'] as $key) {
                            if (!empty($item[$key]) && strtolower((string) $item[$key]) !== 'string') {
                                return mb_substr((string) $item[$key], 0, 80);
                            }
                        }
                    }
                }
            }
        }

        if (preg_match('/\b(\d{6,}(?:\.\d+)?)\b/', $raw, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /** @param mixed $parsed */
    private static function extractMessage(mixed $parsed, string $raw): string
    {
        $messages = [];
        if (is_array($parsed)) {
            foreach (['mensagem', 'message', 'error_description', 'descricao', 'detail'] as $key) {
                if (!empty($parsed[$key]) && is_string($parsed[$key])) {
                    $messages[] = $parsed[$key];
                }
            }

            foreach (['erros', 'errors', 'mensagens', 'resultadoList'] as $listKey) {
                if (!empty($parsed[$listKey]) && is_array($parsed[$listKey])) {
                    foreach ($parsed[$listKey] as $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        foreach (['mensagem', 'message', 'descricao', 'detail'] as $key) {
                            if (!empty($item[$key]) && is_string($item[$key])) {
                                $messages[] = $item[$key];
                            }
                        }
                    }
                }
            }
        }

        $messages = array_values(array_filter(array_map(
            static fn (string $message): string => trim($message),
            $messages
        ), static fn (string $message): bool => $message !== '' && strtolower($message) !== 'string'));

        if ($messages !== []) {
            return implode('; ', array_unique($messages));
        }

        return mb_substr($raw, 0, 300);
    }

    private static function category(int $httpStatus, string $raw, string $bankText, ?string $code): string
    {
        $text = mb_strtolower($raw . ' ' . $bankText . ' ' . (string) $code);

        if (str_contains($text, 'invalid_scope') || str_contains($text, 'escopo')) {
            return 'permission_scope';
        }
        if (str_contains($text, 'token') || str_contains($text, 'oauth') || str_contains($text, 'client secret')) {
            return 'credential';
        }
        if (str_contains($text, '30 minuto')
            || str_contains($text, 'processamento')
            || str_contains($text, 'processo de baixa')
            || str_contains($text, 'liquidação')
            || str_contains($text, 'liquidacao')) {
            return 'processing_window';
        }
        if (str_contains($text, '"mensagem":"string"') || str_contains($text, "'mensagem':'string'")
            || (str_contains($text, 'mensagem') && str_contains($text, 'codigo') && str_contains($text, 'string'))) {
            return 'sandbox_limit';
        }
        if ($httpStatus === 0 || str_contains($text, 'could not resolve host') || str_contains($text, 'timeout') || str_contains($text, 'curl error')) {
            return 'network';
        }
        if ($httpStatus === 401 || $httpStatus === 403) {
            return 'credential';
        }
        if ($httpStatus === 404) {
            return 'not_found';
        }
        if ($httpStatus >= 500) {
            return 'bank_unavailable';
        }
        if (in_array($httpStatus, [400, 409, 422], true)) {
            return 'validation';
        }

        return 'unknown';
    }

    /** @return array{0:string,1:string} */
    private static function messageAndHint(
        string $bank,
        string $operation,
        string $category,
        int $httpStatus,
        string $bankText,
        string $fallback
    ): array {
        return match ($category) {
            'permission_scope' => [
                "{$bank} recusou a autorização da API por escopo não liberado.",
                'Confira no portal do banco se o Client ID/App Key possui o produto e os escopos desta operação.',
            ],
            'credential' => [
                "{$bank} recusou a autenticação da API.",
                'Revise credenciais, certificado, token, ambiente e permissões do aplicativo bancário.',
            ],
            'processing_window' => [
                "{$bank} ainda está processando este boleto. Tente novamente em alguns minutos.",
                'Aguarde a janela operacional do banco antes de consultar ou alterar o boleto novamente.',
            ],
            'sandbox_limit' => [
                "{$bank} retornou uma resposta placeholder do sandbox. A infraestrutura do SindG está chamando o banco, mas essa massa não simula a operação real.",
                'Use massa/convênio de homologação real do banco para validar o comportamento final.',
            ],
            'network' => [
                "Não foi possível conectar ao {$bank}.",
                'Verifique DNS, rede, certificado e disponibilidade do ambiente bancário; tente novamente depois.',
            ],
            'bank_unavailable' => [
                "{$bank} está temporariamente indisponível para esta operação.",
                'Tente novamente em instantes. Se persistir, consulte os logs de integração e o status do banco.',
            ],
            'not_found' => [
                "{$bank} não encontrou dados para esta operação.",
                'Confira conta, convênio, nosso número e período consultado. Em sandbox, pode ser ausência de massa de teste.',
            ],
            'validation' => [
                self::validationMessage($bank, $bankText, $fallback),
                'Revise os dados enviados e consulte os logs de integração se a mensagem do banco não for suficiente.',
            ],
            default => [
                $fallback !== '' ? $fallback : "Não foi possível concluir a operação bancária em {$bank}.",
                $httpStatus > 0 ? 'Consulte os logs de integração para o diagnóstico técnico.' : 'Tente novamente e verifique conectividade.',
            ],
        };
    }

    private static function validationMessage(string $bank, string $bankText, string $fallback): string
    {
        if ($bankText !== '' && !str_contains(mb_strtolower($bankText), '{') && !str_contains(mb_strtolower($bankText), 'client error')) {
            return "{$bank}: {$bankText}";
        }

        return $fallback !== '' ? $fallback : "{$bank} recusou os dados enviados.";
    }
}
