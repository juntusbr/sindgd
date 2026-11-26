# Histórico de certificados externos

## Contexto
O sistema legado permitia abrir uma visão de certificados a partir do cadastro do contribuinte. No SindG, a emissão e guarda do certificado pertencem a sistema externo.

## Problema atual
O SindG já atua como base de conformidade e adimplência, mas não deve simular emissão ou histórico de certificados sem integração real com o sistema responsável.

## Proposta de evolução
- Manter a ação "Certificados" em Contribuintes como item informativo nesta fase.
- Em fase futura, integrar com o sistema externo para consultar histórico por CNPJ, contribuinte, `external_code` ou chave de autorização REPIS.
- Preservar o SindG como gatekeeper de elegibilidade, não como emissor do certificado.
- Não alterar o sistema externo de certificados no curto prazo; os ajustes necessários devem ficar no SindG.
- Preferir que o sistema de certificados consuma dados do SindG, primeiro por CSV compatível e depois por API consultiva/versionada.

## Impacto esperado
- Evita duplicidade de responsabilidade entre sistemas.
- Deixa claro para usuário e equipe que certificados dependem de integração externa.
- Mantém espaço de UI alinhado ao legado sem criar comportamento falso.

## Critério de aceite futuro
- Exportação CSV do SindG compatível com os layouts já consumidos pelo sistema de certificados.
- API SindG documentada para consulta incremental de contribuintes, escritórios, adimplência/REPIS e alterações cadastrais.
- Autenticação/token por tenant ou por integração técnica definida.
- Histórico consultivo sem permitir emissão dentro do SindG.
