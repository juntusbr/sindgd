# 2026-05-07 - Documento CPF/CNPJ em Escritórios

## Objetivo
Dar semântica ao documento do escritório e permitir máscara correta para CPF ou CNPJ.

## Entrega
- Migration `038_accountant_document_type.sql` com `accountants.document_type`.
- Select de tipo de documento no modal de Escritórios.
- Máscara dinâmica para CPF e CNPJ.
- Consulta BrasilAPI apenas quando o tipo selecionado é CNPJ.
- Autopreenchimento auxiliar de nome, fantasia, CEP e endereço quando CNPJ retorna dados.

## Regras
- CPF não aciona API externa.
- CNPJ usa consulta auxiliar, sem sobrescrever campos já preenchidos.
- O documento continua opcional.
- `document_type = unknown` representa documento não informado ou não classificado.
