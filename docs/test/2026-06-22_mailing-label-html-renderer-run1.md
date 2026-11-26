# 2026-06-22 - Mailing Label HTML Renderer Run 1

## Objetivo

Validar o corte da Fase 28C que moveu a renderização HTML das etiquetas de Mala Direta do `MailingController` para `App\Services\MailingLabelHtmlRenderer`.

## Comandos

```bash
php -l app/Controllers/MailingController.php
php -l app/Services/MailingLabelHtmlRenderer.php
php -l tasks/test_mailing_label_html_renderer.php
php tasks/test_mailing_label_html_renderer.php
```

## Resultado

- Sintaxe PHP validada sem erros.
- Smoke test confirmou:
  - título da página de impressão;
  - configuração de página A4;
  - destinatário;
  - remetente;
  - contexto de contribuição;
  - aviso de endereço incompleto;
  - texto extra do modelo.

## Observações

- O teste não acessa banco.
- A rota pública de impressão de etiquetas permanece a mesma.
- A mudança é arquitetural: o controller deixa de carregar CSS/HTML de impressão e delega a apresentação ao renderer.
