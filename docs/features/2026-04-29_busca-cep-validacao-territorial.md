# 2026-04-29 - Busca de CEP com Validação Territorial Leve

## Objetivo
Adicionar busca de CEP via ViaCEP para agilizar preenchimento em Cidades e Escritórios, preservando a regra de conformidade: somente Contribuintes precisam pertencer à base territorial do sindicato.

## Entrega
- Migration `019_cities_reference_zip_code.sql`.
- Campo `cities.reference_zip_code` como CEP de referência operacional.
- Endpoint `POST /api/master-data/cities/resolve/` para validar cidade ativa do tenant.
- Utilitário frontend `public/assets/js/cep_lookup.js`.
- Modal de Cidades preenchendo município, UF, IBGE e CEP de referência via ViaCEP.
- Modal de Escritórios preenchendo CEP, endereço, bairro, cidade e UF via ViaCEP.

## Regras
- `reference_zip_code` não delimita território e não substitui `cities`.
- Escritório pode estar fora da base territorial; nesse caso a interface apenas alerta e mantém o endereço.
- Contribuintes continuam usando `city_id` vindo de `cities` e não recebem busca de CEP nesta entrega.
- Nenhum fluxo usa `window.alert()`.

## Rotas
- `POST /api/master-data/cities/resolve/`

## Auditoria e Logs
- Alterações em cidades seguem registrando `audit_logs`.
- O endpoint de resolução registra log técnico quando ViaCEP retorna cidade fora da base territorial.
