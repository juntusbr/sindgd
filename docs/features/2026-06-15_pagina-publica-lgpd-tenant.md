# Página Pública LGPD por Tenant

## Objetivo

Disponibilizar um aviso público de Privacidade/LGPD por sindicato, sem login, usando modelo global SHZ com possibilidade de exceção por tenant e dados institucionais do sindicato.

## Entrega

- Rota pública canônica: `GET /privacidade/{subdominio}/`.
- Fallback técnico: `GET /privacidade/?tenant={subdominio}` para ambientes sem rewrite.
- Layout público leve, fora do app autenticado.
- Texto global editável no SHZ Master em `/admin/shz/privacy-notices/`.
- Exceção por sindicato quando houver texto próprio validado juridicamente.
- Fallback fixo do SindG quando a migration `079_privacy_notice_templates.sql` ainda não estiver aplicada.
- Texto identifica sindicato como controlador operacional e SHZ/SindG como operadora da plataforma.
- Canal de atendimento calculado por `contribution_email` e fallback para `email`.
- Variável `{privacy_url}` disponível nos templates de e-mail da Mala Direta.
- Link de privacidade exibido no descadastro público quando o token permite resolver o tenant.

## Limites

- Não cria campo novo de DPO/encarregado.
- O texto é editável pela SHZ; o sindicato não edita nesta fase.
- Não substitui parecer jurídico nem política formal aprovada pelo sindicato.
- Não expõe dados de contribuintes, usuários, boletos, logs, credenciais ou registros internos.

## Testes

- Acessar `/privacidade/{subdominio}/` para tenant ativo.
- Acessar `/privacidade/?tenant={subdominio}` como fallback.
- Validar 404 amigável para slug inexistente/inativo.
- Confirmar que a página renderiza com logo/e-mails/site vazios.
- Confirmar que modelo global é usado quando não há exceção por tenant.
- Confirmar que exceção por tenant substitui apenas o texto daquele sindicato.
- Confirmar que novos templates de Mala Direta incluem `{privacy_url}`.
- Confirmar que opt-out público exibe link de privacidade do tenant.
