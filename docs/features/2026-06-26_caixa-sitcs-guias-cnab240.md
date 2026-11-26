# Fase 29 — Caixa SITCS: Guias CNAB240

**Status:** entregue tecnicamente; pendente homologação com convênio real Caixa.

## Contexto

Para o sindicato que usa Contribuição Sindical Urbana pela Caixa, a operação não é boleto SIGCB comum. O fluxo correto é **Guia SITCS** transmitida por arquivo CNAB240 no Conexão SITCS Caixa/Portal da Entidade.

O SindG continua usando `boletos` como entidade financeira interna para preservar adimplência, relatórios, baixa e histórico, mas a UI e os arquivos devem tratar Caixa SITCS como **guia**.

## Entregue

- Migration `092_caixa_sitcs_guides.sql`.
- Campos SITCS em `bank_accounts`:
  - `caixa_sitcs_enabled`;
  - `caixa_sitcs_entity_type`;
  - `caixa_sitcs_union_code_5`;
  - `caixa_sitcs_payment_type`;
  - `caixa_sitcs_min_amount`;
  - `caixa_sitcs_max_amount`.
- `boletos.bank_registration_method` passa a aceitar `caixa_sitcs`.
- Novo provider `CaixaSitcsCnabProvider`.
- Novo serviço de remessa `CnabCaixaSitcs240Service`.
- Novo serviço de retorno `CnabCaixaSitcs240ReturnService`.
- Novo parser de LOG de pré-crítica `CnabCaixaSitcs240PreCriticaService`.
- `ProviderFactory::forCnab()` roteia Caixa 104 para SITCS somente quando a conta tem `caixa_sitcs_enabled = 1`.
- Contas bancárias Caixa exibem seção “Guias SITCS”.
- Boletos > Retornos CNAB permite importar LOG de pré-crítica SITCS.

## Fluxo Operacional

1. Configurar banco Caixa 104, agência e conta.
2. Na conta, habilitar “Usar esta conta para Guias SITCS”.
3. Informar tipo de entidade sindical e código sindical SITCS de 5 dígitos.
4. Configurar se aceita pagamento divergente:
   - não aceita;
   - aceita qualquer valor;
   - aceita valor dentro de range.
5. Gerar a remessa em Boletos > CNAB.
6. Transmitir o arquivo no Conexão SITCS/Portal da Entidade.
7. Baixar e importar o LOG de pré-crítica no SindG.
8. Corrigir rejeições e reenviar quando necessário.
9. Importar retorno D+1/banco de guias para confirmação e liquidação.

## Regras Técnicas

- Header de arquivo usa layout `101`.
- Header de lote usa versão `060`.
- Segmentos obrigatórios: `P` e `Q`.
- Segmento `Y-53` é gerado apenas quando a conta permite pagamento divergente por qualquer valor ou range.
- Segmento `Q` carrega capital social, CNAE, tipo de entidade e código sindical.
- LOG SITCS com código `000` registra aceite da pré-crítica sem baixar pagamento.
- LOG SITCS com código diferente de `000` registra divergência para correção.
- Baixa financeira só ocorre pelo retorno CNAB D+1/banco de guias.

## Fora do Escopo

- Automatizar o Conexão SITCS Caixa.
- Envio automático de arquivo ao Portal da Entidade.
- Substituir `CaixaSigcbProvider`.
- Criar tabela financeira nova para guias.

## Observações

`CaixaSigcbProvider` permanece no código como trilha separada para boleto Caixa comum. Para Contribuição Sindical Urbana deste sindicato, a rota operacional é SITCS CNAB240.
