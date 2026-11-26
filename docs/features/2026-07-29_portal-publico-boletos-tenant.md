# 2026-07-29 - Fase 32: Portal Público de Boletos por Tenant

## Objetivo

Criar uma primeira versão do Portal do Contribuinte para consulta pública de boletos/guias por CNPJ, com publicação controlada pela SHZ Master por tenant e por Tipo de Contribuição.

## Entrega

- Nova rota pública preferencial: `GET /portal/{subdominio}/boletos/`.
- Fallback físico: `GET /portal/boletos/?tenant={subdominio}`.
- API pública: `POST /api/public/boletos/search/`.
- Configuração SHZ no detalhe do sindicato, aba **Portal Público**.
- Controle SHZ para ocultar/exibir o link **Privacidade e LGPD** no portal. Default: oculto até aprovação jurídica.
- Tabelas de configuração:
  - `tenant_public_boleto_portal_settings`;
  - `tenant_public_boleto_portal_types`;
  - `public_boleto_portal_access_logs`.
- Migration incremental `110_public_boleto_portal_privacy_toggle.sql` adiciona `privacy_link_enabled`.
- Consulta pública limitada a boletos/guias de `contribution_type_id` publicado pela SHZ.
- Separação visual:
  - `bank_registration_method = caixa_sitcs` aparece como **Guia Caixa**;
  - demais métodos aparecem como **Boleto**.

## Regras

- Tenant sem configuração fica com portal desativado e nenhum tipo público.
- Captcha simples local fica ativo por padrão e passa a ser fallback para a Fase 32B.
- Link de Privacidade/LGPD fica oculto por padrão.
- Status públicos: `open`, `partial`, `paid`.
- Status `cancelled` e `voided` não aparecem.
- Segunda via pública é gerada/reaproveitada apenas para `open` e `partial`.
- Documento duplicado no tenant bloqueia a consulta automática com mensagem amigável.
- Logs públicos mascaram CNPJ e usam hash de IP/documento para rate limit.

## Tenant 13

- A migration pré-seleciona apenas tipos ativos com descrição contendo **Patronal**.
- O portal permanece desativado até a SHZ habilitar explicitamente.
- Contribuição Sindical / Guias SITCS não aparecem enquanto a SHZ não publicar o respectivo tipo.

## Atualização 2026-07-29 — Fase 32B

- Criada a tela **SHZ Master > Plataforma > Segurança anti-bot**.
- Provedor anti-bot global configurável:
  - nenhum;
  - captcha simples;
  - provider externo cadastrado.
- Providers externos configuráveis em lista:
  - reCAPTCHA Enterprise;
  - Cloudflare Turnstile.
- Secrets externas são armazenadas criptografadas por provider.
- Cada tenant pode usar o padrão global, usar uma opção interna ou escolher um provider externo específico na aba **Portal Público**.
- O link do portal aparece em **Configurações > Institucional > Perfil do Sindicato** como texto/ação, com botões **Copiar link** e **Abrir portal** quando habilitado.
- O sindicato pode configurar, em **Configurações > Institucional > Perfil do Sindicato**, quais dados institucionais aparecem no rodapé do portal:
  - nenhum e-mail;
  - apenas e-mail institucional;
  - apenas e-mail de contribuições;
  - ambos os e-mails;
  - endereço;
  - telefone;
  - celular.
- Esses campos são dados públicos de contato e não alteram o SMTP/remetente técnico de envio.
- O link **Privacidade e LGPD** continua controlado por toggle separado e permanece oculto até aprovação jurídica.
- A proteção de borda com WAF/Cloudflare fica como etapa futura para bloquear sondagens antes do PHP.

## Arquivos Principais

- `app/Controllers/PublicController.php`
- `app/Controllers/ShzAdminController.php`
- `app/Repositories/PublicBoletoPortalRepository.php`
- `views/public/boleto_portal.php`
- `views/pages/shz_sindicato_details.php`
- `views/pages/shz_antibot.php`
- `app/Services/AntiBotService.php`
- `app/Database/Migrations/109_public_boleto_portal.sql`
- `app/Database/Migrations/111_antibot_settings_public_portal.sql`
- `app/Database/Migrations/114_public_boleto_portal_contact_visibility.sql`

## Testes Esperados

- Tenant sem portal habilitado não exibe cobranças.
- Tenant 13 com Patronal publicado não exibe Sindical/SITCS.
- CNPJ inválido, inexistente e duplicado retornam mensagens amigáveis.
- Boletos pagos aparecem sem ação de segunda via.
- Boletos em aberto/parciais abrem segunda via por token público seguro.
- Acesso público não expõe IDs técnicos, credenciais, payload bancário, e-mails ou logs internos.
