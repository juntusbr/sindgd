# Validação automática de CRC dos escritórios via JUCESP

## Contexto
`accountants.crc_number` e `accountants.crc_status` (`active`/`inactive`/`unknown`) já existem no cadastro de escritórios (ver `docs/database_schema.md`), mas são preenchidos manualmente — não há hoje nenhuma fonte automática que confirme se o registro no Conselho Regional de Contabilidade está de fato regular.

## Investigação 2026-06-24
Durante pesquisa sobre APIs da JUCESP (motivada por outra pergunta, sobre captação de empresas novas — ver `captacao-empresas-novas-jucesp.md`), foi identificada a API **`jucesp-crc`** no catálogo "Integrador SP" (`integrador.sp.gov.br`/`api.prodesp.sp.gov.br`), descrita como "operações relacionadas à consulta da situação do cadastro dos contadores".

- Está na categoria "APIs para Governo" do catálogo — mesmo padrão de acesso credenciado/conveniado (B2G) observado nas demais APIs da JUCESP, não uma chamada pública anônima.
- Não foi possível confirmar, sem acesso autenticado à documentação completa, o schema exato de resposta (quais campos retorna sobre o contador) nem os requisitos formais de credenciamento para um sistema privado como o SindG.

## Problema atual
- `crc_status` é autodeclarado pelo sindicato/operador no cadastro do escritório, sem verificação cruzada — um escritório pode estar com CRC suspenso/cancelado no Conselho e o sistema continuar marcando `active` indefinidamente.

## Proposta de evolução (pendente de investigação adicional)
- Contato direto com Prodesp/JUCESP para esclarecer: requisitos de credenciamento, custo (se houver), e schema de resposta da API `jucesp-crc`.
- Se viável, criar uma rotina (manual via botão "Verificar CRC" no cadastro do escritório, ou batch periódico) que consulta a API e atualiza `crc_status` automaticamente, sempre com `crc_number` preenchido como pré-requisito.
- **Não substituir o valor manual sem confirmação** — mesmo princípio já adotado para IE/NIRE em `consulta-fiscal-ie-nire.md`: fonte automática complementa, não sobrescreve silenciosamente.

## Impacto esperado
- Reduz risco de o sindicato confiar num escritório com CRC irregular sem saber.
- Mesmo padrão de conformidade já buscado para CNPJ/CCT — substitui autodeclaração por verificação quando uma fonte oficial existir e for acessível.

## Critério de aceite futuro
- Confirmação de que o sindicato (pessoa jurídica privada) pode se credenciar como consumidor da API `jucesp-crc`.
- Schema de resposta documentado e mapeado para `crc_status`.
- Consulta auditada (log de quando/quem disparou a verificação) e com tratamento de indisponibilidade da API externa.
- Campo automático nunca sobrescreve valor manual sem confirmação explícita do operador.
