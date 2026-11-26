# Índice consolidado da auditoria AppSec

- Início da auditoria: 2026-08-13
- Inventário e fonte da verdade: [`00-inventario.md`](./00-inventario.md)
- Metodologia: análise estática em lotes unitários, com um endpoint, tela ou componente por vez.
- Progresso atual: **106 de 387 itens concluídos; 281 pendentes**.

Este arquivo é o ponto central do relatório. Os achados detalhados ficam separados por categoria para evitar mistura de domínios e manter os volumes revisáveis. A situação de cada item continua sendo controlada exclusivamente pelo inventário.

## Relatórios por categoria e severidade

| Ordem | Categoria/arquivo | Estado | Crítico | Alto | Médio | Baixo | Informativo | Total |
| ---: | --- | --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 00 | [Infraestrutura TLS, HSTS e cookies](./00-infraestrutura-tls.md) | Levantamento; confirmações de produção pendentes | — | — | — | — | — | — |
| 01 | [Autenticação, identidades e acesso](./01-autenticacao-identidade.md) | **Fechado: 24 itens** | 0 | 20 | 55 | 27 | 18 | **120** |
| 02 | [Dados pessoais](./02-dados-pessoais.md) | Em andamento: 73 itens concluídos | 0 | 10 | 134 | 23 | 27 | **194** |
| 03 | [Financeiro](./03-financeiro.md) | Aguardando categoria anterior | 0 | 0 | 0 | 0 | 0 | **0** |
| 04 | [Administração e permissões](./04-administracao-permissoes.md) | Aguardando categoria anterior | 0 | 0 | 0 | 0 | 0 | **0** |
| 05 | [Upload e download de arquivos](./05-arquivos.md) | Aguardando categoria anterior | 0 | 0 | 0 | 0 | 0 | **0** |
| 06 | [Demais endpoints de escrita](./06-demais-escritas.md) | Aguardando categoria anterior | 0 | 0 | 0 | 0 | 0 | **0** |
| 07 | [Leituras públicas ou de baixo risco](./07-leituras-baixo-risco.md) | Aguardando categoria anterior | 0 | 0 | 0 | 0 | 0 | **0** |

O volume 00 é um levantamento de infraestrutura anterior à auditoria unitária e não usa classificação CVSS por achado; por isso suas colunas permanecem como “—”.

## Identificação única e estável dos achados

- Volume 01: `AUTH-001...`
- Volume 02: `DADOS-001...`
- Volume 03: `FIN-001...`
- Volume 04: `ADMIN-001...`
- Volume 05: `ARQ-001...`
- Volume 06: `WRITE-001...`
- Volume 07: `READ-001...`

O ID é permanente: corrigir, aceitar risco, mover ou reclassificar um achado não autoriza renumeração ou reutilização. Novos achados usam o próximo número disponível do volume. A numeração local `1., 2., 3.` dentro de cada endpoint permanece apenas para leitura.

## Escopo concluído no volume 01

- Autenticação: login, logout, segundo fator, reenvio e telas públicas relacionadas.
- Recuperação e alteração de senha: solicitação, consumo do token, troca autenticada e resets administrativos.
- Identidades: criação de usuários globais e de tenant, incluindo variantes de rota por path/query.
- Acesso privilegiado: início/fim de impersonação e provisionamento inicial de tenant com administrador.

O detalhe integral, incluindo IDs `AUTH-001...AUTH-120`, CWE, CVSS, evidências, recomendações, logging e verificações sem achado, foi preservado em [`01-autenticacao-identidade.md`](./01-autenticacao-identidade.md). A seção “Fechamento do volume 01” documenta o diff contra o inventário e classifica as rotas adjacentes ainda pendentes.

## Próximo item aprovado pela priorização

`GET /app/mala-direta` será o próximo item do volume 02. `GET /mala-direta/descadastro` foi fechado com cinco novos achados: alteração imediata por GET suscetível a scanner/prefetch (`DADOS-190`, Médio), bearer reutilizável em query/access log (`DADOS-191`, Baixo), consulta pública sem índice/rate limit (`DADOS-192`, Médio), replay que substitui a primeira data sem evento imutável (`DADOS-193`, Baixo) e fila alterada sem reconciliar a campanha (`DADOS-194`, Médio). Entropia do token, tenant scoping, SQL parametrizado, hash/máscara do e-mail, resposta genérica e escaping HTML foram confirmados; lint, oito smoke checks transacionais, provas de escaping/redação e inspeção dos índices locais passaram. A tela postal foi priorizada pela exposição e seleção em massa de nomes, documentos e endereços em vários fluxos; esta indicação não inicia sua auditoria.

## Regras de continuidade

- Um item por vez; nenhuma correção automática durante a fase de relatório.
- Ao concluir um item, registrar a seção no volume da categoria e marcar o inventário.
- Atribuir o próximo ID estável do prefixo do volume e atualizar a contagem de severidades desta tabela.
- Se um endpoint atravessar categorias, registrá-lo no volume de seu risco/objetivo predominante e referenciar outros volumes quando necessário.
- Manter neste índice apenas progresso, limites de escopo e links; evidências detalhadas permanecem nos volumes.
