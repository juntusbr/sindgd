# 2026-06-23 — Tenant Boleto Template Repository Run 1

## Escopo

Validação da extração da leitura, snapshot e persistência dos textos/templates de boleto do tenant para `App\Repositories\TenantBoletoTemplateRepository`, dentro da Fase 28C de Arquitetura Modular Progressiva.

## Comandos Executados

```bash
php -l app/Repositories/TenantBoletoTemplateRepository.php
php -l app/Controllers/TenantModuleController.php
php -l tasks/test_tenant_boleto_template_repository.php
php tasks/test_tenant_boleto_template_repository.php --tenant 9
```

## Resultado

Status: `OK`

- `data()` retornou configurações gerais, catálogo global de templates e tipos de contribuição ativos.
- Template inexistente foi resolvido para fallback `legacy_a4`.
- `save()` gravou configuração geral do boleto e textos por tipo de contribuição.
- `snapshot()` retornou cor, flags e textos salvos.
- Tipo de contribuição inexistente foi ignorado com segurança.
- Teste rodou em transação e executou rollback ao final.

## Correção Encontrada

O smoke test encontrou conflito ao executar `save()` dentro de uma transação externa (`There is already an active transaction`). O repository foi ajustado para abrir/fechar transação apenas quando ainda não houver transação ativa, permitindo uso seguro em testes e em serviços compostos futuros.

## Observações

`TenantModuleController` continua responsável por permissão, validação de payload, normalização/limpeza dos textos, auditoria e resposta HTTP. As queries, snapshot e transação de persistência foram concentradas no repository.
