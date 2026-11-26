# 2026-06-22 - Boleto Generation Services Run 1

## Objetivo

Validar o primeiro smoke test dedicado aos serviços extraídos do `BoletoController` na Fase 28C:

- `App\Repositories\BoletoGenerationRepository`;
- `App\Services\BoletoGenerationService`;
- `App\Services\BoletoBankRegistrationService`.

O teste foi desenhado para não chamar bancos externos e não deixar lote ou boleto persistido.

## Ambiente

- Projeto: SindG-SHZ
- Tenant usado: `9`
- Exercício usado: `2026`
- Tipo encontrado automaticamente pelo teste: `12 - Teste El`
- Data da execução: `2026-06-22`

## Comando

```bash
php tasks/test_boleto_generation_services.php --tenant 9 --year 2026
```

## Resultado

Passou com sucesso:

- encontrou CCT ativa para o tipo/exercício;
- encontrou contribuintes vinculados ao tipo;
- consultou boletos existentes sem erro;
- executou geração local com lista vazia e confirmou rollback sem persistir lote;
- executou pós-registro bancário com lista vazia e confirmou que nenhuma API bancária foi chamada;
- confirmou contadores `api_attempted`, `api_registered` e `api_errors` zerados.
- forçou indisponibilidade controlada do OAuth Sicoob sandbox usando `127.0.0.1:9` dentro de transação;
- confirmou que o erro de rede é marcado como `retryable`;
- confirmou criação de item em `api_retry_queue`;
- confirmou rollback transacional ao final do cenário.
- simulou credencial bancária incompatível e confirmou erro estruturado não retentável antes de tentativa de API.

## Cenário Ignorado

- Provider sem API: ignorado porque a massa do tenant testado não possui conta Sicoob ativa sem credencial API utilizável.

## Observação

A primeira execução dentro do sandbox do Codex falhou por bloqueio de conexão ao banco. A execução funcional foi repetida fora do sandbox, sem expor credenciais.

## Próximo Passo

Criar cenários adicionais para pós-registro bancário com:

- provider sem API com massa dedicada;
- erro bancário 4xx não retryable retornado pelo provider.
