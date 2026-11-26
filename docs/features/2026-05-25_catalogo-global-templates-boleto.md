# 2026-05-25 — Catálogo Global de Templates de Boleto

## Resumo
Criada a fundação para templates de boleto por tenant sem liberar edição estrutural da ficha bancária. A SHZ controla o catálogo global e os arquivos versionados; o tenant escolhe o template ativo e edita identidade/textos em Institucional.

## Entregue
- Migration `064_global_boleto_print_templates.sql`.
- Tabela global `boleto_print_templates`.
- Campo `tenant_boleto_settings.template_key`.
- Seed do template `legacy_a4`.
- Admin SHZ em `/admin/shz/provider-settings/`, seção **Templates globais de boleto**.
- Endpoints:
  - `GET /admin/shz/api/boleto-templates/`;
  - `PUT /admin/shz/api/boleto-templates/`.
- `/api/settings/boleto-template/` agora retorna templates ativos e aceita `settings.template_key`.
- Renderização da segunda via usa `views/boletos/templates/{template_key}.php` com fallback para `legacy_a4`.

## Regras
- Tenant não edita HTML/CSS do boleto.
- SHZ mantém os arquivos estruturais em código versionado.
- Template precisa existir fisicamente em `views/boletos/templates/`.
- Estrutura FEBRABAN, linha digitável, código de barras e ficha de compensação permanecem protegidos.
- Tenant edita identidade, logos e textos institucionais.

## Próximos passos
- Criar variações aprovadas quando necessário, por exemplo `simples_sem_carta`.
- Adicionar preview SHZ com boleto de exemplo.
- Implementar envio de boleto por e-mail usando o template ativo do tenant.
