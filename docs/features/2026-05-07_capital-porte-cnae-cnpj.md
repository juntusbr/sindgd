# 2026-05-07 - Capital Social, Porte e CNAE via CNPJ

## Objetivo
Melhorar o wizard de Contribuintes com máscara monetária no capital social e uso mais completo da consulta CNPJ.

## Entrega
- Capital social digitado com máscara monetária brasileira e persistido como decimal.
- Consulta CNPJ tenta resolver CNAE contra `activities`.
- Consulta CNPJ tenta resolver porte contra `company_sizes`.
- Novo endpoint `/api/master-data/company-sizes/resolve/`.
- Fluxo assistido para cadastrar CNAE ou porte sugerido pela API quando o usuário tem `tenant.master_data.manage`.
- Fluxo assistido para cadastrar Cidade sugerida pelo CEP/CNPJ quando ela não está na base territorial.
- Atualização imediata dos selects do wizard após cadastro assistido, sem exigir reload da página.
- Perguntas de cadastro assistido são exibidas em fila quando CNPJ/CEP identifica múltiplos itens ausentes, preservando CNAE, porte e cidade sem sobrescrever o modal anterior.
- Telefone e e-mail retornados pela consulta CNPJ passam a preencher `phone` e `email_1` somente quando os campos estiverem vazios.
- Cidade resolvida pelo CEP fica travada visualmente para preservar coerência territorial, com opção explícita de alteração manual.

## Regras
- Nenhum CNAE ou porte é cadastrado automaticamente.
- Nenhuma cidade é cadastrada automaticamente.
- Dados externos são sugestão, não fonte de verdade.
- Usuário sem permissão de Cadastros Base apenas recebe alerta quando o item está fora da base.
- Capital social mascarado é convertido para decimal antes de salvar.
- Regime continua seleção manual da base interna do sindicato. A consulta CNPJ pode expor flags como Simples/MEI, mas isso não equivale de forma confiável ao cadastro operacional de Regimes do SindG.
- Fax retornado por fonte externa não é persistido nesta fase porque o cadastro de Contribuintes não possui campo operacional dedicado para fax.
