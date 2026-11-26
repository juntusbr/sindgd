# Replicação do Polimento de Tabelas e Botões

## Objetivo
Levar para as páginas principais o padrão aprovado no cadastro de Contribuintes: tabelas com espaçamento mais confortável, ações compactas por ícone e tooltips explicativos.

## Entrega
- Criado helper global `public/assets/js/action_buttons.js`.
- Criadas classes globais para ações de linha e espaçamento de tabelas em `public/assets/css/style.css`.
- Aplicado em Escritórios, Boletos, CCT, Cadastros Base, REPIS, Arrecadação, Relatórios, Mala Direta, Usuários e Sindicatos SHZ.
- Escritórios ganhou tabela mais enxuta: dados de CRC ficam junto do responsável técnico e a coluna de carteira resume total, ativos e REPIS.

## Regra de UI
Listagens devem priorizar leitura rápida. Quando houver várias ações por linha, usar ícones compactos com `title`, `aria-label` e tooltip Bootstrap. Botões textuais ficam reservados para CTAs principais da página.
