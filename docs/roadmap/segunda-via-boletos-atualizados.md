# Segunda Via e Impressão de Boletos Atualizados

Status: entregue como HTML imprimível em 2026-05-05.

## Contexto
O SindG já possui boletos, CalendarService, feriados e motor de encargos de mora. A auditoria legada prevê impressão/geração de boletos bancários e segunda via atualizada após vencimento.

## Entrega Atual
O sistema possui preview de segunda via em `/app/boletos/` e HTML imprimível em `/app/boletos/segunda-via/`.

Regras entregues:
- Recalcula multa/juros até a data de referência escolhida.
- Exibe valor nominal, multa, juros, total atualizado, valor pago, saldo e dias de atraso.
- Permite apenas boletos `open` e `partial`; `paid` e `cancelled` retornam conflito.
- Não persiste encargos no preview/impressão; persistência continua restrita à baixa manual ou retorno bancário futuro.
- Renderiza textos configurados em **Institucional > Boletos e Textos** para cabeçalho, rodapé e conteúdo longo por tipo de contribuição.
- Registra log técnico e evento consultivo em `audit_logs`.

## Impacto Esperado
- Permite atendimento operacional ao contribuinte inadimplente.
- Usa o motor de mora como base real de cobrança.
- Prepara o caminho para boleto registrado/CNAB.

## Critério de Aceite Entregue
- Boleto vencido exibe valor atualizado com multa e juros.
- Boleto não vencido mantém valor nominal.
- Visualização/impressão registra usuário, data e filtros.
- Ação respeita tenant, permissões e status do boleto.

## Evolução Futura
- Gerar PDF nativo, se houver necessidade operacional.
- Emitir linha digitável e código de barras real quando a fase CNAB/boletos registrados estiver pronta.
- Validar compatibilidade bancária completa entre tipo de contribuição, conta, carteira, convênio e layout de remessa.
- Implementar template de boleto por tenant conforme [`template-boleto-tenant.md`](template-boleto-tenant.md), separando carta/informativo institucional e ficha bancária.
- Evoluir para o [`Portal do Contribuinte`](portal-contribuinte-boletos-guias.md), onde o próprio contribuinte consulta boletos e Guias Caixa por CNPJ, com proteção anti-robô, identidade visual do tenant e abas separadas.
