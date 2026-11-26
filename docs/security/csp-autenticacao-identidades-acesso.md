# CSP — Autenticação, identidades e acesso

- Fonte dos achados: `docs/security/01-autenticacao-identidade.md` (AUTH-001 a AUTH-120).
- Plano de correção: `docs/security/01-plano-correcao.md`.
- Revisão: 2026-08-20.
- Escopo: registrar o que já foi corrigido e o que ainda falta para Content Security Policy e XSS neste volume, sem reauditar endpoints ou criar novos achados.

## Resumo executivo

Os quatro fluxos HTML públicos sensíveis de autenticação já usam CSP estrita em modo enforcement no código. Os quatro achados de XSS armazenado documentados também tiveram seus sinks corrigidos; CSP é defesa em profundidade, não a correção primária desses sinks.

O fechamento ainda possui duas frentes distintas:

1. **Obrigatória para encerrar os achados existentes:** executar I4 e comprovar os headers depois de PHP-FPM, Apache e qualquer proxy/CDN/cache publicado.
2. **Hardening adicional em projeto separado:** adotar CSP transversal nas telas administrativas autenticadas, cujo layout compartilhado ainda utiliza scripts inline e dependências CDN.

| Superfície | Estado atual | O que falta |
|---|---|---|
| `/login` | CSP estrita no código | Evidência publicada I4 |
| `/senha/recuperar` | CSP estrita no código | Evidência publicada I4 |
| `/senha/redefinir` | CSP estrita no código | Evidência publicada I4 |
| `/auth/2fa` | CSP estrita no código, inclusive no guard | Evidência publicada I4 |
| APIs JSON de autenticação/identidade | CSP não aplicável por desenho | Manter validação, autorização e respostas JSON seguras |
| XSS de usuários/tenants documentado | Sinks corrigidos e testados | CSP administrativa apenas como defesa adicional |
| Aviso público de privacidade | Tokens escapados, HTML final sanitizado e CSP própria | A CSP atual ainda permite CDN/estilo inline e não representa o perfil fechado das páginas de autenticação |
| Layout administrativo autenticado | Sem CSP central fechada | Projeto transversal descrito abaixo |

## Modelo de defesa contra XSS adotado

As correções usam controles em camadas, cada um com uma responsabilidade diferente:

1. **Validação de entrada:** nomes, e-mails, subdomínios e demais campos são normalizados e limitados; controles, formatos inválidos e marcação onde somente texto é permitido são recusados. Isso reduz estados inválidos, mas não substitui proteção na saída.
2. **Saída contextual e DOM seguro:** dados destinados a texto são renderizados com `textContent`, criação explícita de nós DOM ou `htmlspecialchars` no contexto HTML correto. Esta é a correção principal para os sinks comuns de XSS.
3. **Sanitização somente para HTML rico:** quando o produto permite marcação, como no aviso de privacidade, os tokens são escapados antes da composição e o HTML completo é sanitizado ao final por allowlist. Não se aplica um sanitizador genérico a nomes/e-mails nem se codifica a resposta JSON.
4. **CSP como defesa em profundidade:** restringe quais scripts, estilos, frames, conexões e formulários o navegador aceita. Ela reduz o impacto de um sink residual, mas não torna seguro um `innerHTML` vulnerável e não substitui a saída contextual.

Queries preparadas/parametrizadas continuam obrigatórias para SQL injection, mas não corrigem XSS: o banco pode armazenar com segurança uma string que ainda seria perigosa se posteriormente inserida como HTML executável.

### Aplicação nos achados documentados

- [x] AUTH-020 e AUTH-049: validação server-side mais construção DOM com `textContent` na listagem de usuários.
- [x] AUTH-094: validação de nome/e-mail mais renderização textual na listagem global.
- [x] AUTH-116: validação e DOM seguro na tabela de tenants; no aviso de privacidade, tokens escapados antes da sanitização final por allowlist.
- [x] AUTH-008, AUTH-011, AUTH-015 e AUTH-017: terceiros e scripts inline removidos das páginas sensíveis; assets locais executam sob CSP fechada.
- [ ] AUTH-009, AUTH-013, AUTH-016 e AUTH-018: controles existem no código, mas permanecem parciais até a evidência externa I4.

## CSP pública de autenticação já implementada

`AuthController::authSensitivePageHeaders()` é chamado antes de renderizar login, recuperação, redefinição e segundo fator. A política atual é:

```text
default-src 'none';
base-uri 'none';
connect-src 'self';
font-src 'self';
form-action 'self';
frame-ancestors 'none';
img-src 'self' data:;
script-src 'self';
style-src 'self'
```

As respostas também enviam `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer` e `Cache-Control: no-store, private, max-age=0`. Os scripts e estilos dessas páginas são locais e não dependem de `unsafe-inline`, nonce, hash ou domínio externo.

Respostas JSON não recebem CSP porque não constroem documento executável no navegador. Seus controles relevantes continuam sendo `Content-Type`, autenticação/autorização, validação, ausência de HTML executável e consumo seguro no frontend.

## Pendente obrigatório — I4

Objetivo: provar que a política emitida pela aplicação chega intacta ao cliente publicado.

### Execução

- [ ] Criar teste HTTP parametrizado por base URL para `/login/`, `/senha/recuperar/`, `/senha/redefinir/` e `/auth/2fa/`.
- [ ] Exercitar o HTTPS real de staging (`sindgd.shz.com.br`) passando por Apache e PHP 8.3-FPM; repetir no endereço de produção quando o mesmo código for publicado.
- [ ] Confirmar uma única CSP, sem política duplicada, removida ou substituída por camada intermediária.
- [ ] Confirmar `frame-ancestors 'none'` e `X-Frame-Options: DENY` também em redirects/guards.
- [ ] Confirmar `no-store`, `no-referrer` e `nosniff` nas quatro superfícies.
- [ ] Servir uma página de origem distinta em teste controlado e comprovar no navegador que cada tela não pode ser enquadrada.
- [ ] Registrar ambiente, data, rota, status e headers observados sem cookies, tokens ou outros segredos.

### Critério de encerramento

I4, AUTH-009, AUTH-013, AUTH-016 e AUTH-018 só serão marcados como corrigidos após a evidência do ambiente publicado. Testes diretos no processo PHP comprovam o código, mas não substituem essa validação de infraestrutura.

## Projeto separado — CSP administrativa transversal

O layout `views/layouts/main.php` é compartilhado pelo restante da aplicação e ainda carrega JavaScript inline, jQuery, Tabler e ApexCharts por CDN. Ativar uma política fechada globalmente hoje quebraria telas não migradas. O rollout será incremental e não reabrirá os sinks AUTH já corrigidos.

### Estratégia

1. Criar um emissor central de headers HTML com nonce criptográfico novo por resposta e perfil CSP ativável por rota.
2. Hospedar localmente e fixar por versão/checksum as dependências atualmente carregadas por CDN.
3. Extrair scripts inline para assets locais; reservar nonce apenas para pequenos blocos de bootstrap que não possam ser removidos.
4. Migrar primeiro as telas administrativas de identidade e acesso: usuários tenant/global, detalhes e provisionamento de tenant, perfil/troca de senha, impersonação e autenticação recente.
5. Publicar `Content-Security-Policy-Report-Only` no staging somente para o lote migrado; coletar violações por automação de navegador, sem criar endpoint público de telemetria nesta etapa.
6. Após zerar violações e passar os fluxos funcionais, trocar o lote para enforcement e avançar ao próximo.

Política-alvo inicial:

```text
default-src 'self';
base-uri 'none';
object-src 'none';
frame-ancestors 'none';
form-action 'self';
script-src 'self' 'nonce-{por-resposta}';
style-src 'self' 'nonce-{por-resposta}';
img-src 'self' data: blob:;
font-src 'self';
connect-src 'self'
```

Não será permitido `unsafe-inline` em `script-src`. Exceções de estilo exigidas por componentes deverão ser identificadas no Report-Only e removidas ou documentadas antes de enforcement; não serão liberadas silenciosamente.

### Testes e aceite por lote

- [ ] Nenhuma violação CSP inesperada no navegador.
- [ ] Nenhum script remoto ou inline sem nonce.
- [ ] Criação/listagem de usuário, convite, reset, provisionamento de tenant e troca de senha continuam funcionando.
- [ ] Step-up com senha+2FA, início/fim de impersonação, modais, tabelas, toasts e gráficos continuam funcionando.
- [ ] Tentativa de framing externo é bloqueada.
- [ ] Payloads XSS permanecem inertes mesmo quando o header CSP é removido no teste, comprovando que os sinks continuam seguros por si mesmos.
- [ ] Rollback pode remover somente o header do lote sem desfazer as correções contextuais de XSS.

## Decisões registradas

- CSP pública de autenticação: enforcement estrito, sem terceiros e sem `unsafe-inline`.
- CSP administrativa: projeto separado, com Report-Only antes de enforcement e rollout por lotes.
- Correção de XSS: saída contextual/DOM seguro é obrigatória; CSP nunca será aceita como correção isolada.
- HTML rico: sanitização final por allowlist; dados comuns permanecem texto.
- Trial, contratos e demais decisões de identidade não fazem parte deste projeto CSP.
