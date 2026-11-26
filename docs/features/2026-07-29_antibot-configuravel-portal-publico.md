# 2026-07-29 - Fase 32B: Anti-bot Configurável e Portal Público

## Objetivo

Preparar o Portal Público de Boletos para proteção anti-bot real sem depender ainda da decisão final entre reCAPTCHA e Cloudflare Turnstile.

## Entrega

- Nova tela **SHZ Master > Plataforma > Segurança anti-bot**.
- Nova migration `111_antibot_settings_public_portal.sql`.
- Nova migration `112_antibot_configurable_providers.sql`.
- Nova migration `113_recaptcha_enterprise_provider_settings.sql`.
- Configuração global SHZ:
  - nenhum;
  - captcha simples;
  - provider externo configurado.
- Lista de providers externos configuráveis:
  - reCAPTCHA Enterprise;
  - Cloudflare Turnstile;
  - nome operacional;
  - status ativo/inativo;
  - site key;
  - secret key criptografada;
  - hostnames permitidos;
  - modo de falha;
  - superfícies habilitadas.
- Para **reCAPTCHA Enterprise**, o provider também grava:
  - Google Cloud Project ID;
  - modo de credencial: conta de serviço JSON ou API key;
  - ação esperada (`public_boleto_search`);
  - score mínimo.
- Override por tenant na aba **Portal Público** do detalhe do sindicato, podendo herdar o padrão SHZ ou escolher um provider específico.
- Portal público usa `anti_bot_token` para provedores externos e `captcha` para fallback simples.
- Institucional do tenant exibe link do portal como texto/ação com **Copiar link** e **Abrir portal** quando habilitado.

## Regras

- O captcha simples segue como fallback/local enquanto não houver chave externa configurada no provider escolhido.
- reCAPTCHA usa o fluxo Enterprise: o front gera token com `grecaptcha.enterprise.execute()` e o backend cria assessment em `projects/{PROJECT_ID}/assessments`.
- O link LGPD permanece controlado por `privacy_link_enabled` e deve ficar oculto até aprovação jurídica.
- Login e recuperação de senha não recebem captcha nesta entrega.
- WAF/Cloudflare de borda fica documentado como próxima etapa para reduzir sondagens antes do PHP.

## Testes Esperados

- Portal público não exibe frases internas sobre liberação SHZ/SITCS.
- Captcha simples bloqueia consulta sem resposta.
- reCAPTCHA/Turnstile sem secret não quebram a página e caem no fallback simples.
- SHZ consegue manter reCAPTCHA Enterprise e Turnstile cadastrados ao mesmo tempo, escolhendo um como padrão global ou por tenant.
- Configuração global exige sessão SHZ e salva com auditoria.
- API administrativa sem sessão retorna `401`.
- Logs não contêm secret key nem token anti-bot externo.
