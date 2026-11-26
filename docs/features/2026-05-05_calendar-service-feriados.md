# 2026-05-05 - CalendarService e Infraestrutura de Feriados

## Objetivo
Criar o Oráculo de Datas do SindG para calcular vencimentos bancários efetivos com base em fins de semana e feriados nacionais/municipais.

## Entrega
- Tabela `holidays` para feriados nacionais globais e municipais por tenant/cidade.
- `CalendarService` com verificação de dia útil e prorrogação para o próximo dia útil.
- `HolidaySyncService` para sincronizar feriados nacionais via BrasilAPI e feriados municipais via provider configurável.
- Geração de boletos passa a gravar `due_date` efetivo.

## Decisões Técnicas
- Não há CRUD visual de feriados nesta entrega.
- APIs externas alimentam a tabela local, mas a geração de boletos consulta apenas o banco.
- Em lotes com contribuintes de cidades diferentes, cada boleto recebe seu vencimento efetivo municipal; o lote usa vencimento geral sem cidade específica.

## Fora de Escopo
- Tela administrativa de feriados.
- API pública de consulta de calendário.
- Cálculo de multa/juros por segunda via.
