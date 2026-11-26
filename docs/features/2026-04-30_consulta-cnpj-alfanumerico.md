# 2026-04-30 - Consulta de CNPJ e preparação para CNPJ alfanumérico

## Objetivo
Adicionar autocomplete de dados cadastrais no wizard de Contribuintes, usando BrasilAPI como apoio operacional e mantendo a base interna do SindG como fonte de verdade para conformidade territorial e econômica.

## Entrega
- Novo utilitário `public/assets/js/cnpj_lookup.js`.
- Integração em `/app/contribuintes/`.
- Novo endpoint `POST /api/master-data/activities/resolve/` para resolver CNAE retornado por API externa contra `activities` do tenant.
- Backend de Contribuintes passou a normalizar CNPJ em maiúsculas, com máscara canônica, aceitando formato numérico atual e formato alfanumérico `[A-Z0-9]{12}[0-9]{2}`.

## Regras
- BrasilAPI é apenas autocomplete; a resposta externa não é persistida integralmente.
- CNPJ alfanumérico é aceito para preenchimento manual mesmo que a API externa ainda não suporte consulta.
- Cidade continua resolvida por `cities`; CNAE principal continua resolvido por `activities`.
- QSA, sócios e dados externos não necessários ao cadastro não são armazenados.

## Atualizações posteriores
- **2026-05-11** — Validação completa dos dígitos verificadores (ASCII menos 48, mod-11) implementada via `App\Support\Cnpj`. Aplicada em todos os controllers de entrada de dados e também no `cnpj_lookup.js` (client-side, sem requisição à BrasilAPI para CNPJs com DV inválido). Ver `2026-05-11_cnpj-validacao-unificada.md`.
