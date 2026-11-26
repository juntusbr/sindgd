# 2026-07-07 — Sicoob API/Bolepix e Caixa SITCS: ajustes operacionais

## Escopo

Registro das decisões e correções feitas durante a validação operacional do tenant 13:

- Bolepix Sicoob em produção;
- ações de cancelar, alterar vencimento e reabrir boleto API;
- impressão de QR Code Pix na segunda via;
- diagnóstico dos retornos Caixa SITCS/SM-EDI.

## Sicoob Bolepix

- Tenant 13 testado com conta Sicoob API em produção e Bolepix habilitado.
- O SindG envia `codigoCadastrarPIX=1`; não envia chave Pix avulsa no payload do Sicoob.
- A chave/conta recebedora precisa estar liberada no Sicoob para o convênio/beneficiário. Se o produto Pix/Bolepix não estiver habilitado no banco, o boleto pode ser registrado sem QR ou retornar rejeição bancária.
- A segunda via agora renderiza QR Code localmente quando `pix_qr_code`/`pix_copy_paste` contém payload EMV copia-e-cola, usando `bacon/bacon-qr-code`. Payload em imagem, base64 ou URL continua suportado.
- O boleto de teste usado para validar o QR Code foi removido localmente após o teste para não afetar relatórios.

## Ações de boleto API

Regra de ouro: boleto registrado via API não pode ter estado local diferente do banco.

| Ação | Comportamento |
|---|---|
| Alterar vencimento | Chama `alterarVencimento()` no provider e atualiza `due_date` somente após sucesso. |
| Cancelar | Chama `cancelBoleto()` no provider e só muda para `cancelled` após sucesso. |
| Reabrir | Bloqueado para boleto API; gerar novo boleto se precisar cobrar novamente. |
| Desconsiderar baixa duplicada | Usar status `voided` com justificativa. Não apagar boleto pago/parcial. |

Registros antigos sem `bank_registration_method = 'api'` também são tratados como API quando têm `nosso_numero` e conta bancária com credencial API ativa/configurada. A listagem expõe essa decisão como `is_api_registered`, usada pela UI para esconder/bloquear ações que forjariam divergência.

## Baixa manual de legados

Atualização de 2026-07-08:

- O modal de baixa manual agora consulta `GET /api/boletos/payment-preview/` ao abrir e ao trocar a data de pagamento.
- A prévia mostra total calculado, base, encargos e dias de atraso antes de salvar.
- Se o operador não editou o campo **Valor pago**, o sistema sugere o total recalculado para evitar baixa parcial involuntária.
- Para boletos legados/acordos, a opção **Quitar pelo valor informado** permite encerrar como `paid` mesmo quando o total recalculado seria maior. A ação exige justificativa e registra `settle_as_paid`, `calculated_total_amount` e `waived_amount` na auditoria/log.

## Caixa SITCS / SM-EDI

Achados do material analisado em `docs/docCAIXA_webservice` e do último log SM-EDI:

- A remessa `sindg_remessa_caixa_sitcs_cnab240_13_000005_20260707_221112.rem` foi enviada pelo SM-EDI em 2026-07-07 20:23:34.
- Assunto EDI: `TCS.E1E63G.S2TCS.260707REM`.
- O log registrou armazenamento da mensagem no servidor e não mostrou erro de DNS nessa transmissão.
- Não foi encontrado arquivo recebido de pré-crítica/processamento no material copiado.
- Os `.RET` encontrados são espelhos da remessa e não devem ser importados como retorno real.
- O visualizador `~visaoCNAB4204.html` reporta serviço inválido/não suportado, mas contém o CNAB enviado; isso não é confirmação nem rejeição bancária.

Conclusão: a geração CNAB já está ajustada ao layout corrigido, mas ainda falta localizar o retorno real da Caixa. Enquanto esse retorno não chegar, erro de pagamento `0009 - TITULO NAO CADASTRADO` significa que a guia ainda não está cadastrada/disponível para pagamento na base da Caixa.

## Validações executadas

- Sintaxe PHP validada nos arquivos alterados de boletos/API.
- JS inline da página de boletos extraído e validado com `node --check`.
- Teste real Sicoob Bolepix confirmou QR Code funcional na impressão.
- Teste de classificação/localização confirmou bloqueio de reabertura para boleto API legado.
