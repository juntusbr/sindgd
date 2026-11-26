# 2026-05-15 - Perfil Institucional do Sindicato

## Resumo
O perfil institucional passou a separar dados editáveis pelo sindicato de dados estruturais controlados pela SHZ.

## Entregue
- Permissão `tenant.settings.manage` para escrita do perfil.
- Campos institucionais: código sindical e e-mail de contribuições.
- Upload de logo do sistema, logo de relatórios e logo de boletos.
- Segunda via de boleto passa a exibir beneficiário, CNPJ do sindicato, código sindical e e-mail de contribuições quando disponíveis.
- Vigência do acesso aparece como leitura a partir de `tenant_limits.subscription_expires_at`.

## Regras
- Sindicato edita dados operacionais e identidade visual.
- SHZ controla CNPJ, subdomínio, status, módulos, limites e vigência contratual/comercial.
- `logo_boleto` tem prioridade; fallback para `logo_report` e depois `logo`.
- Upload aceita PNG, JPG e WebP até 2 MB.
