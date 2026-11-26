# 2026-05-15 - Mapeamento de Template de Boleto por Tenant

## Resumo
Foi documentado o layout legado de boleto do Sindicato do Comércio Varejista de Araraquara e o estado atual da segunda via HTML do SindG.

## Decisões
- O boleto possui duas camadas: carta/informativo institucional e ficha bancária.
- A carta institucional pode ser configurável por tenant e tipo de contribuição.
- A ficha bancária precisa seguir FEBRABAN/banco e não deve ser quebrada por customizações visuais.
- O template atual continua como fallback.

## Documento Principal
- [`docs/roadmap/template-boleto-tenant.md`](../roadmap/template-boleto-tenant.md)

## Próximo Passo
Implementar `tenant_boleto_settings`, extrair o HTML do controller e criar template inicial `araraquara_legacy`.
