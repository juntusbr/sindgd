# Arquitetura do Sistema - SindG-SHZ

## Fluxo de Requisição
1. Toda requisição deve chegar em `public/index.php`.
2. O `Router` interpreta a URL amigável.
3. O `Controller` correspondente é acionado.
4. Se for uma rota de API, o Controller retorna um JSON via `Model`.
5. Se for uma rota Web, o Controller carrega a `View` dentro de um `Main Layout`.

## Autenticação
- `GET /login/` renderiza a tela de login.
- `POST /auth/login/` valida e-mail, senha, `role`, status do usuário e, para perfis de sindicato, status do tenant.
- A sessão guarda `user`, `tenant_id`, `role` e `features`; para `super_admin`, `tenant_id = null` e `features = []`.
- `super_admin` é identidade global SHZ e entra em `/admin/shz/` sem depender de tenant ativo.
- `admin_sindicato` e `operador_sindicato` entram em `/app/dashboard/`.
- Perfis externos de contribuinte e contador não fazem login no Core.
- Rotas protegidas devem chamar `requireUser()`, `requireRole()` ou `requireFeature()` no controller.

## Separacao de Paineis
- **SHZ Master:** exclusivo para `super_admin`, usa `ShzAdminController`, dark mode e rotas `/admin/shz/*`.
- **SindG Tenant:** acessível por `admin_sindicato` e `operador_sindicato`, usa `TenantDashboardController`, light mode e rotas `/app/*`.
- **Modo suporte:** `super_admin` pode assumir temporariamente o contexto de um tenant via impersonate; ações são registradas em `audit_logs.impersonated_by`.
- `requireFeature()` valida permissao administrativa do tenant e feature ativa em `$_SESSION['user']['features']`.
- O menu lateral do tenant mostra apenas modulos ativos no JSON `tenants.features`.

## Fronteira de Produto
- O SindG-SHZ Core é backoffice e motor de arrecadação.
- Portal de certificados é sistema externo, integrado por API.
- Contribuintes e escritórios de contabilidade permanecem como entidades cadastrais sem autenticação local.
- REPIS no SindG atua como validador/gatekeeper de elegibilidade e adimplência; a emissão do certificado permanece fora do Core.

## Cadastros e Master Data Tenant
- A auditoria legada em `docs/ref/Auditoria 0.1 sind Admin.md` define 12 entidades cadastrais fundamentais para o motor de conformidade ativa.
- Esses cadastros pertencem ao tenant e são geridos por usuários do sindicato conforme RBAC.
- SHZ pode apoiar em modo suporte, com rastreabilidade em `audit_logs.impersonated_by`, mas não é dona operacional dos dados cadastrais do tenant.
- O desenho completo, dependências e milestones ficam em `docs/architecture/cadastros_master_data.md`.
- A política para evitar redundâncias de compatibilidade em desenvolvimento fica em `docs/architecture/dev_compatibility_policy.md`.
- A base técnica de LGPD, privacidade, dados confidenciais e segredos fica em `docs/architecture/lgpd_privacidade_dados.md`.
- A auditoria de tooltips e botões de ação fora do padrão fica em `docs/architecture/tooltips-action-buttons-audit.md`.

## Apache e Rotas Amigáveis
- O `DocumentRoot` ideal é `public/`.
- O vhost deve permitir `AllowOverride All` para que `public/.htaccess` envie rotas amigáveis ao front controller.
- No ambiente atual, ha diretorios fisicos em `public/` para rotas como `/login/`, `/admin/shz/`, `/app/dashboard/` e `/api/...`, pois o Apache esta com `AllowOverride None`. Isso e workaround de infraestrutura, nao uma camada de compatibilidade de produto.
- Links e chamadas `fetch` usam barra final para evitar redirect em requisicoes `POST`.
- **PUT, PATCH e DELETE também requerem diretório físico** com `index.php` que carrega o front controller — sem `AllowOverride All`, o Apache retorna 405 para esses métodos em caminhos sem correspondência física. O ID do recurso vai na query string (`?id=X`), nunca como segmento dinâmico de URL (ex: `/api/master-data/cities/?id=1`, não `/api/master-data/cities/1/`).
- A tela 404 personalizada do SindG ja existe no roteador e em `public/erro/404/`, mas so aparece no dominio real quando o vhost respeita `ErrorDocument 404 /erro/404/` e/ou encaminha rotas inexistentes para `public/index.php`.
- Quando o Apache for configurado corretamente, o `public/index.php` nao deve precisar de nova rota para cada pagina inexistente: o `Router::notFound()` ja diferencia pagina web de API e devolve 404 amigavel. O trabalho pendente e de infraestrutura, documentado em `docs/roadmap/atencao-rotas-amigaveis-apache.md`.

## Padronização de Dados
- **Contribuintes:** Vinculados por CNPJ e NIRE.
- **Financeiro:** Tipos de contribuição e tabelas de valores alimentam boletos por contribuinte, exercício e capital social.
- **Adimplência:** A Fase 6 cria `boletos` como verdade operacional mínima; a Fase 7 usa essa base no REPIS Gatekeeper. CNAB/remessa/retorno ficam em evolução posterior.

## Auditoria
- Escritas sensíveis registram eventos em `audit_logs`.
- Eventos globais SHZ usam `tenant_id = NULL`.
- Eventos operacionais usam o tenant afetado e preenchem `impersonated_by` quando feitos por suporte.

## Logs Técnicos
- `audit_logs` é a trilha de negócio/segurança persistida no banco.
- Logs técnicos ficam em `storage/logs/` e servem para diagnóstico operacional.
- Os arquivos usam rotação semanal no formato `sindg_week_{W}_{Y}.log`.
- `storage/.htaccess` bloqueia acesso HTTP direto em ambientes Apache.
- O diretório `storage/logs` deve ser gravável pelo usuário do PHP/webserver; quando necessário, usar permissão operacional `775`.
- Dados sensíveis como senhas, tokens, segredos, cookies e authorization são mascarados antes da escrita.

## Historico de Features
- As entregas funcionais ficam registradas em `docs/features/` no formato `YYYY-MM-DD_nome-da-feature.md`.

## Roadmap e Dívida Técnica
- Melhorias planejadas e decisões adiadas ficam em `docs/roadmap/`.
- A evolução do Logger para arquivos por canal/módulo está registrada em `docs/roadmap/logger-canais-modulos.md`.
- Em desenvolvimento, nao manter redundancias apenas por compatibilidade historica; a regra esta em `docs/architecture/dev_compatibility_policy.md`.
