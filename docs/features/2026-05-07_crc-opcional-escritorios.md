# 2026-05-07 - CRC Opcional em Escritórios

## Objetivo
Flexibilizar o cadastro de Escritórios para permitir registro parcial sem CRC, evitando que operadores inventem dados para vencer validações rígidas herdadas do legado.

## Entrega
- Migration `037_soften_accountant_crc.sql` removendo a unicidade por CRC e tornando `crc`/`crc_number` nullable.
- Backend aceitando `crc_number` vazio e validando apenas o nome do escritório como obrigatório.
- Normalização suave do CRC quando informado: uppercase, trim e caracteres seguros.
- UI com CRC opcional ao lado de Responsável Técnico.

## Regras
- CRC é dado informativo/de conformidade, não chave única.
- `crc_status = unknown` permanece o padrão.
- `accountants.crc` continua existindo como campo legado interno, sincronizado com `crc_number`.
- Não há validação externa contra conselho nesta fase.
