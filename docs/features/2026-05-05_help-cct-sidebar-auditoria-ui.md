# 2026-05-05 - Help CCT e auditoria de navegação financeira

## Objetivo
Reduzir confusão na transição do sistema legado para o SindG v2.0, deixando claro que Tipos de Contribuição são moldes e que as tabelas de valores ficam em CCT.

## Entrega
- Item **CCT e Tabelas de Valores** adicionado ao grupo Financeiro da sidebar.
- Aba Tipos de Contribuição em `/app/master-data/` recebeu alerta explicativo com botão **Ir para CCT**.
- Documentação atualizada com a separação legado vs v2.0.
- Roadmap atualizado com riscos técnicos restantes: proteção de faixas usadas, gaps em faixas e engine de mala direta.

## Decisões
- Nenhuma migration nesta entrega.
- Não houve alteração na regra de cálculo.
- `direct_mail_enabled` continua apenas como flag cadastral até a futura engine de mala direta.
