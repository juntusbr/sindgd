# 2026-05-08 — Refinamento de Contas Bancárias e Feriados

## Entrega
- Refinada a aba **Contas** em Cadastros Base para separar finalidade interna de Tipo de Contribuição.
- Adicionado tipo de conta **Sem uso**, além de Conta corrente e Aplicações.
- Adicionada a flag **Registrar boletos desta conta no banco**, usada para controlar elegibilidade de remessa CNAB.
- Criada a aba **Feriados** em Cadastros Base para manutenção manual de feriados municipais por cidade do tenant.
- Adicionados filtros de Feriados por ano, município da base, escopo e busca textual.
- Feriados municipais vindos de API podem ser editados pelo operador e passam a ser identificados como ajuste manual.

## Regras
- Tipo de Contribuição continua sendo a entidade arrecadatória e aponta para uma conta.
- Finalidade interna é apenas texto operacional da conta.
- Contas `unused` não entram em novos vínculos operacionais.
- Remessa CNAB exige conta ativa, operacional e com registro bancário habilitado.
- Feriados nacionais aparecem como somente leitura; feriados municipais manuais podem ser criados, editados e excluídos.
- Feriados municipais sincronizados podem ser corrigidos pelo operador; a correção vira `manual_override`.
- Escritas em feriados limpam o cache do `CalendarService`.

## Fora do escopo
- Impressão de cheques do legado.
- Homologação bancária fina.
- CRUD SHZ global de feriados nacionais.
