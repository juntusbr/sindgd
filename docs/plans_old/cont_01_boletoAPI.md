# Plano: Fase 16 — `alterarVencimento` via API (Sicoob + BB)

## Contexto

O registro de boletos já é feito via API (instantâneo). A alteração de vencimento, porém, ainda depende de instrução CNAB com janela de até 24h de processamento noturno — criando uma race condition documentada na seção "Atenção Operacional" do `docs/features/2026-05-11_banking-api-endpoints-auditoria.md`. A Fase 16 prioriza a eliminação dessa janela implementando `PATCH /boletos/{nossoNumero}` nos dois providers API ativos (Sicoob v3 e BB v2).

---

## Arquivos Críticos

| Arquivo | Papel |
|---|---|
| `app/Contracts/BankingProvider.php` | Interface — receberá novo método |
| `app/Banking/SicoobApiProvider.php` | Implementar PATCH Sicoob |
| `app/Banking/BBApiProvider.php` | Implementar PATCH BB |
| `app/Banking/SicoobCnabProvider.php` | Stub `\BadMethodCallException` |
| `app/Controllers/BoletoController.php` | Novo método `updateDueDate()` |
| `public/index.php` | Nova rota `PATCH /api/boletos/due-date` |
| `docs/features/2026-05-11_banking-api-endpoints-auditoria.md` | Atualizar status ✅ |
| `docs/api_endpoints.md` | Documentar novo endpoint |

---

## Passo 1 — Contrato `BankingProvider.php`

Adicionar após `testConnection()`:

```php
/**
 * Alter the due date of a registered boleto via bank API.
 * CNAB providers throw \BadMethodCallException (not applicable).
 *
 * @param array<string, mixed> $account
 * @param string $newDueDate ISO 8601 (YYYY-MM-DD)
 */
public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void;
```

---

## Passo 2 — `SicoobApiProvider.php`

**Endpoint:** `PATCH /boletos/{nossoNumero}`  
**Schema:** `BoletoAlteracao` (confirmado em `docs/docSICOOB_API/Cobranca_Bancaria.md`, linha 2238)  
**Resposta sucesso: HTTP 204 No Content**  
**Headers:** `Authorization: Bearer {token}` + `client_id: {clientId}`

Campos obrigatórios (`*` na doc):
- `numeroCliente` (int64) = `account['agreement_code']` — "Número que identifica o contrato do beneficiário no Sisbr"
- `codigoModalidade` (int32) = `3` (CAUCIONADA, igual ao registro)

Objeto de alteração — apenas um por requisição:
- `prorrogacaoVencimento.dataVencimento` = nova data em `YYYY-MM-DD`

Adicionar após `testConnection()`:

```php
public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void
{
    $token    = $this->resolveToken();
    $client   = $this->buildHttpClient($account);
    $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
    $payload  = [
        'numeroCliente'           => (int) ($account['agreement_code'] ?? 0),
        'codigoModalidade'        => 3,
        'prorrogacaoVencimento'   => ['dataVencimento' => $newDueDate],
    ];

    $tenantId  = (int) ($account['tenant_id'] ?? 0);
    $accountId = (int) ($account['id'] ?? 0);

    $start = hrtime(true);
    try {
        // 204 No Content on success
        $client->patch("boletos/{$nossoNumero}", [
            RequestOptions::HEADERS => [
                'Authorization' => "Bearer {$token}",
                'client_id'     => $clientId,
                'Content-Type'  => 'application/json',
            ],
            RequestOptions::JSON => $payload,
        ]);
        $ms = (int) ((hrtime(true) - $start) / 1e6);
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
            ['nossoNumero' => $nossoNumero, 'newDueDate' => $newDueDate], null, 204, $ms, true);
    } catch (ClientException $e) {
        $ms   = (int) ((hrtime(true) - $start) / 1e6);
        $body = (string) $e->getResponse()->getBody();
        $code = $e->getResponse()->getStatusCode();
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
            ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $body);
        throw new BankingApiException("Sicoob API erro ao alterar vencimento {$nossoNumero}: {$body}", $code, $e);
    } catch (ServerException $e) {
        $ms   = (int) ((hrtime(true) - $start) / 1e6);
        $code = $e->getResponse()->getStatusCode();
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
            ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $e->getMessage());
        throw new BankingApiException("Sicoob API erro 5xx ao alterar vencimento {$nossoNumero}", $code, $e);
    } catch (TransferException $e) {
        $ms = (int) ((hrtime(true) - $start) / 1e6);
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
            ['nossoNumero' => $nossoNumero], null, null, $ms, false, $e->getMessage());
        throw new BankingApiException("Sicoob API timeout/rede ao alterar vencimento {$nossoNumero}: {$e->getMessage()}", 0, $e);
    }
}
```

---

## Passo 3 — `BBApiProvider.php`

**Endpoint:** `PATCH /boletos/{nossoNumero}`  
**Payload BB** (apenas `indicadorNovaDataVencimento` e `alteracaoData` — uma alteração por chamada, conforme doc):
```json
{
  "numeroConvenio": 3128557,
  "indicadorNovaDataVencimento": "S",
  "alteracaoData": {
    "novaDataVencimento": "DD.MM.YYYY"
  }
}
```
**Headers:** `Authorization: Bearer {token}` + `gw-dev-app-key: {clientId}`

Reutilizar `$this->formatDateBB()` já existente para converter YYYY-MM-DD → DD.MM.YYYY.

```php
public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void
{
    $token    = $this->resolveToken();
    $client   = $this->buildHttpClient();
    $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
    $convenio = (int) ($account['agreement_code'] ?? 0);
    $payload  = [
        'numeroConvenio'              => $convenio,
        'indicadorNovaDataVencimento' => 'S',
        'alteracaoData'               => ['novaDataVencimento' => $this->formatDateBB($newDueDate)],
    ];

    $tenantId  = (int) ($account['tenant_id'] ?? 0);
    $accountId = (int) ($account['id'] ?? 0);

    $start = hrtime(true);
    try {
        $client->patch("boletos/{$nossoNumero}", [
            RequestOptions::HEADERS => [
                'Authorization'  => "Bearer {$token}",
                'gw-dev-app-key' => $clientId,
                'Content-Type'   => 'application/json',
            ],
            RequestOptions::JSON => $payload,
        ]);
        $ms = (int) ((hrtime(true) - $start) / 1e6);
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
            ['nossoNumero' => $nossoNumero, 'newDueDate' => $newDueDate], null, 200, $ms, true);
    } catch (ClientException $e) {
        $ms   = (int) ((hrtime(true) - $start) / 1e6);
        $body = (string) $e->getResponse()->getBody();
        $code = $e->getResponse()->getStatusCode();
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
            ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $body);
        throw new BankingApiException("BB API erro ao alterar vencimento {$nossoNumero}: {$body}", $code, $e);
    } catch (ServerException $e) {
        $ms   = (int) ((hrtime(true) - $start) / 1e6);
        $code = $e->getResponse()->getStatusCode();
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
            ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $e->getMessage());
        throw new BankingApiException("BB API erro 5xx ao alterar vencimento {$nossoNumero}", $code, $e);
    } catch (TransferException $e) {
        $ms = (int) ((hrtime(true) - $start) / 1e6);
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
            ['nossoNumero' => $nossoNumero], null, null, $ms, false, $e->getMessage());
        throw new BankingApiException("BB API timeout/rede ao alterar vencimento {$nossoNumero}: {$e->getMessage()}", 0, $e);
    }
}
```

---

## Passo 4 — `SicoobCnabProvider.php`

Adicionar stub para satisfazer a interface:

```php
public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void
{
    throw new \BadMethodCallException('SicoobCnabProvider não suporta alteração de vencimento via API. Use instrução CNAB.');
}
```

---

## Passo 5 — `BoletoController.php` — método `updateDueDate()`

Padrão: idêntico a `syncBankStatus()` mas com PATCH e validação de data. O ID vem de `$this->resolveId([])` (lê `$_GET['id']`), a nova data vem do corpo JSON.

**Guardas:**
1. Permissão: `TENANT_BOLETOS_MANAGE` (mesmo que `syncBankStatus`)
2. `$id > 0` e boleto existe no tenant
3. `bank_registration_method === 'api'` (só boletos digitais)
4. `status === 'open'` (não alterar pagos ou cancelados)
5. `nosso_numero !== ''`
6. `new_due_date` é data válida no formato YYYY-MM-DD e ≥ hoje

**Ação em caso de sucesso:**
```sql
UPDATE boletos SET due_date = :due_date WHERE id = :id AND tenant_id = :tenant_id AND status = 'open'
```

```php
public function updateDueDate(): void
{
    $user = $this->requirePermission(Permissions::TENANT_BOLETOS_MANAGE, true);
    if ($user === null) {
        return;
    }

    $id       = $this->resolveId([]);
    $tenantId = $this->tenantId($user);
    $boleto   = $this->fetchBoleto($id, $tenantId);

    if ($boleto === null) {
        $this->respond(false, [], 'Boleto não encontrado.', 404);
        return;
    }
    if ((string) ($boleto['bank_registration_method'] ?? '') !== 'api') {
        $this->respond(false, [], 'Somente boletos registrados via API suportam alteração de vencimento online.', 422);
        return;
    }
    if ((string) ($boleto['status'] ?? '') !== 'open') {
        $this->respond(false, [], 'Somente boletos em aberto podem ter o vencimento alterado.', 409);
        return;
    }
    $nossoNumero = (string) ($boleto['nosso_numero'] ?? '');
    if ($nossoNumero === '') {
        $this->respond(false, [], 'Boleto sem nosso_numero — registro API pode ter falhado.', 422);
        return;
    }

    $payload    = $this->jsonPayload();
    $newDueDate = trim((string) ($payload['new_due_date'] ?? ''));
    if (!$this->validDate($newDueDate) || $newDueDate < date('Y-m-d')) {
        $this->respond(false, [], 'Nova data de vencimento inválida ou no passado.', 422);
        return;
    }

    $account = $this->fetchCnabAccount((int) $boleto['bank_account_id'], $tenantId);
    if ($account === null) {
        $this->respond(false, [], 'Conta bancária não encontrada.', 404);
        return;
    }

    try {
        $provider = ProviderFactory::for($account);
        $provider->alterarVencimento($account, $nossoNumero, $newDueDate);

        Database::getInstance()->getConnection()->prepare(
            'UPDATE boletos SET due_date = :due_date
             WHERE id = :id AND tenant_id = :tenant_id AND status = "open"'
        )->execute(['due_date' => $newDueDate, 'id' => $id, 'tenant_id' => $tenantId]);

        $this->auditLog('API_UPDATE_DUE_DATE', 'boletos', $id,
            ['due_date' => $boleto['due_date']],
            ['due_date' => $newDueDate, 'nosso_numero' => $nossoNumero],
            $tenantId
        );

        $this->respond(true, ['new_due_date' => $newDueDate], 'Vencimento atualizado com sucesso via API bancária.');
    } catch (BankingApiException $e) {
        $this->respond(false, [], 'Erro na comunicação com o banco: ' . $e->getMessage(), 502);
    } catch (Throwable $e) {
        Logger::write('updateDueDate: erro inesperado', 'ERROR', ['boleto_id' => $id, 'error' => $e->getMessage()]);
        $this->respond(false, [], 'Erro interno ao alterar vencimento.', 500);
    }
}
```

---

## Passo 6 — Rota em `public/index.php`

Adicionar junto às outras rotas PATCH de boletos (linha ~230):

```php
$router->patch('/api/boletos/due-date', static fn (): mixed => $boletoController->updateDueDate());
```

---

## Passo 7 — Atualização de Documentação

### `docs/features/2026-05-11_banking-api-endpoints-auditoria.md`

- Seção **Roadmap de Endpoints — Sicoob > Grupo Boleto**: alterar status de `Fase 16` para `✅ Fase 16` na linha `PATCH /boletos/{nossoNumero}`
- Seção **Roadmap de Endpoints — BB > Grupo Boleto**: idem para `PATCH /boletos/{id}`
- Seção **Atenção Operacional**: adicionar nota informando que a race condition foi eliminada com a entrega da Fase 16

### `docs/api_endpoints.md`

Adicionar linha na tabela de Boletos:
```
| PATCH | `/api/boletos/due-date/?id={id}` | `tenant.boletos.manage` | `{new_due_date: "YYYY-MM-DD"}`. Somente boletos `open` com `bank_registration_method = api`. Chama provider API; atualiza `boletos.due_date` em caso de sucesso. |
```

---

## Verificação

1. **Sicoob sandbox:** `PATCH /boletos/{nossoNumero}` com `prorrogacaoVencimento.dataVencimento` → HTTP **204** No Content (sem body)
2. **BB sandbox:** `PATCH /boletos/{nossoNumero}` com payload `indicadorNovaDataVencimento: "S"` + `alteracaoData.novaDataVencimento` → HTTP 200 com `dataAtualizacao`
3. **DB:** `SELECT due_date FROM boletos WHERE id = X` deve refletir a nova data
4. **Logs:** `bank_api_logs` deve registrar entrada `alterarVencimento` com `success = 1`
5. **Guarda de status:** chamada em boleto `paid` ou `cancelled` deve retornar HTTP 409
6. **Guarda de método:** chamada em boleto CNAB deve retornar HTTP 422 com mensagem clara
7. **Data passada:** `new_due_date` no passado deve retornar HTTP 422

---

## Observações

- **Sicoob payload confirmado** via `docs/docSICOOB_API/Cobranca_Bancaria.md` (schema `BoletoAlteracao`, linha 2238): campo é `prorrogacaoVencimento.dataVencimento`, resposta é 204. Nenhuma ambiguidade pendente.
- **BB constraint:** a API BB só aceita uma alteração por chamada e exige boleto com ≥ 30 min de vida. Se o boleto for muito recente, o banco retorna 4xx — o controller vai retornar o erro da API sem mascarar, pois é informação relevante para o operador.
- **SicoobCnabProvider** é o único provider CNAB ativo; o stub é necessário para a interface compilar.
- **Sem migração de banco:** a coluna `due_date` já existe em `boletos`. Nenhuma migration nova é necessária.
