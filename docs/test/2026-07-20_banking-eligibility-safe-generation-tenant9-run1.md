# 2026-07-20 - Elegibilidade Bancária e Geração Segura Tenant 9 Run 1

## Objetivo

Validar as novas funcionalidades de elegibilidade bancária e geração segura usando um tenant diferente do tenant 13, sem gerar cobrança real e sem chamar APIs bancárias externas.

## Tenant

- Tenant usado: `9`
- Nome: `Teste de Homologação`
- Motivo: possui tipo de contribuição Sicoob de homologação e massa suficiente para cenários válido/inválido.

## Comando

```bash
php tasks/test_banking_eligibility_safe_generation.php --tenant 9
```

O script abre transação para as alterações de teste e executa rollback ao final.

## Saída

```text
[PASS] Tenant 9 possui tipo de contribuição Sicoob para teste
[PASS] Tenant de teste possui contribuintes suficientes para cenários válido/inválido
[PASS] Sicoob API: encontrou contribuinte válido localmente
[PASS] Sicoob API: encontrou contribuinte inválido localmente
[PASS] Sicoob API: inválido retorna lista de motivos
[PASS] Caixa SITCS: contribuinte válido passa na pré-validação local
[PASS] Caixa SITCS: contribuinte inválido retorna motivos preventivos
[PASS] Sicoob API: flags de inelegibilidade são persistidas
[PASS] Caixa SITCS: flags de inelegibilidade são persistidas
[PASS] Sicoob API async: endpoint de status retorna estrutura
[PASS] Sicoob API async: total do job correto
[PASS] Sicoob API async: contador de registrados correto
[PASS] Sicoob API async: contador de erros correto
[PASS] Sicoob API async: contador de pendentes correto
[PASS] Sicoob API async: erros retornam com item rastreável
[PASS] Rollback executado: nenhum boleto, job ou flag do teste ficou persistido
[PASS] Teste concluído no tenant 9
```

## Resultado

Validado com sucesso.

## Escopo coberto

- Sicoob API bloqueia contribuintes inelegíveis antes de chamar banco.
- Caixa SITCS retorna motivos preventivos localmente.
- `quality_flags` são gravadas em transação e removidas pelo rollback do teste.
- Job assíncrono retorna estrutura esperada:
  - `total`;
  - `registered`;
  - `errors`;
  - `pending`;
  - `error_items`.

## Observação

O tenant 9 não possui conta Caixa SITCS real configurada. O cenário SITCS foi validado com conta Caixa simulada em memória sobre contribuintes do próprio tenant 9, apenas para exercitar a regra local de elegibilidade. Nenhuma guia/remessa real foi criada.
