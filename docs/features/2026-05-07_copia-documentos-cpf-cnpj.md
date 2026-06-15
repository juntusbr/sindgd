# Cópia Rápida de CPF/CNPJ

## Objetivo
Padronizar a cópia de CPF e CNPJ nas telas operacionais do SindG, reduzindo atrito nas buscas externas, conferências internas e atendimento ao sindicato.

## Entrega
- Criado helper global `public/assets/js/copy_helper.js`.
- Incluído botão compacto com tooltip ao lado de CPF/CNPJ em tabelas, detalhes e painéis de leitura.
- A cópia remove máscara e preserva letras, mantendo compatibilidade com CNPJ alfanumérico.
- Aplicado em Contribuintes, Escritórios, Boletos, Arrecadação, REPIS, Relatórios, Mala Direta, Configurações e Sindicatos SHZ.

## Regra de UX
CPF/CNPJ são identificadores de busca. Sempre que aparecerem como informação de leitura, devem ter ação de cópia próxima e discreta, sem ocupar espaço de coluna com texto adicional.
