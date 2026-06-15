# Template de Boleto por Tenant

Status: fundação entregue; variações avançadas futuras.

## Contexto
O SindG gera segunda via como HTML imprimível em `/app/boletos/segunda-via/`. A saída usa dados reais de `boletos`, `companies`, `contribution_types`, `bank_accounts` e `tenants`.

Em 2026-05-25 foi criada a fundação de template global: a SHZ mantém um catálogo em `boleto_print_templates`, e cada tenant escolhe um `template_key` ativo em `/app/institucional/`. O arquivo estrutural continua versionado em `views/boletos/templates/`, evitando que o tenant altere livremente campos FEBRABAN, código de barras, linha digitável ou ficha de compensação.

O boleto legado do Sindicato do Comércio Varejista de Araraquara mistura duas camadas:

1. **Carta/informativo do sindicato**: cabeçalho institucional, título da contribuição, texto legal, tabela de valores e argumentos de representatividade.
2. **Boleto bancário/FEBRABAN**: recibo/comprovante de entrega, ficha de compensação, linha digitável, código de barras, cedente, sacado, nosso número e instruções bancárias.

A implementação futura deve separar essas camadas para permitir identidade por tenant sem comprometer o layout bancário.

## Estado Atual do SindG

### Endpoint
- Preview JSON: `GET /api/boletos/second-copy/?id={id}&reference_date=YYYY-MM-DD`
- HTML imprimível: `GET /app/boletos/segunda-via/?id={id}&reference_date=YYYY-MM-DD`
- Catálogo SHZ: `GET /admin/shz/api/boleto-templates/`
- Escolha tenant: `GET/POST /api/settings/boleto-template/`

### Tabelas consultadas
- `boletos`
- `companies`
- `cities`
- `contribution_types`
- `bank_accounts`
- `bank_branches`
- `banks`
- `tenants`
- `tenant_boleto_settings`
- `boleto_print_templates`

### Campos do sindicato usados
- `tenants.name`
- `tenants.cnpj`
- `tenants.codigo_sindical`
- `tenants.email`
- `tenants.contribution_email`
- `COALESCE(tenants.logo_boleto, tenants.logo_report, tenants.logo)`

### Campos do contribuinte usados
- `companies.razao_social`
- `companies.cnpj`
- `companies.address`
- `companies.number`
- `companies.district`
- `companies.zip_code`
- `cities.name`
- `cities.uf`

### Campos financeiros usados
- `boletos.protocol`
- `boletos.exercise_year`
- `boletos.due_date`
- `boletos.amount_original`
- `boletos.amount_paid`
- `boletos.status`
- `boletos.linha_digitavel`
- `boletos.codigo_barras`
- `boletos.pix_copy_paste`
- `boletos.pix_qr_code`
- `contribution_types.description`
- `contribution_types.instruction_1` até `instruction_4`
- `contribution_types.fine_percent`
- `contribution_types.monthly_interest_percent`

### Textos fixos atuais
- "Segunda via"
- "Beneficiário"
- "Código sindical"
- "Contribuições"
- "2a Via Atualizada"
- "Referência"
- "Contribuinte"
- "Cobrança"
- "Valor Atualizado"
- "Instruções"
- "Pix"
- "Bolepix disponível para pagamento"
- "Use o Pix copia-e-cola abaixo no aplicativo do banco."
- "Linha digitável e código de barras aparecem quando retornados pelo banco."
- "Documento consultivo gerado pelo SindG. Valores calculados para a data de referência informada e não persistidos no boleto até baixa/retorno bancário."

### Decisão de Governança

- **SHZ controla estrutura:** arquivos PHP em `views/boletos/templates/` e catálogo `boleto_print_templates`.
- **Tenant controla conteúdo:** logos, dados institucionais, textos por tipo de contribuição, exibição de tabela e template ativo.
- **Template global padrão:** `legacy_a4`.
- **Edição livre de HTML/CSS pelo tenant:** fora do escopo, por risco de quebrar ficha bancária, código de barras e conformidade visual.

## Layout Legado — Araraquara

### Cabeçalho
No topo esquerdo, exibe a logo do sindicato. À direita, alinhado à logo, o texto institucional:

```text
SINDICATO DO COMERCIO VAREJISTA DE ARARAQUARA
Aprovado pelo ministério do Trabalho em carta sindical de 18/1/65 C.N.P.J. 43.975.432/0001-20
Av São Paulo, 662 - Cep 14801-060  Araraquara - SP
Fone: (016) 3334-7070 - Fax: 00000000000000
Home page: www.sincomercioararaquara.com.br
Email: contribuicoes@sincomercioararaquara.com.br
```

### Título
Logo abaixo do cabeçalho, o título usa o tipo de contribuição:

```text
CONTRIBUICAO PATRONAL
```

### Texto legal/introdutório
Exemplo legado:

```text
Encaminhamos abaixo a tabela com os valores da CONTRIBUICAO PATRONAL, referente exercício 2026 (De acordo com o Art.8, Inciso II, III,IV e
VI da CF; Art. 513 da CLT Alinea "e" ), que deverá ser recolhida em favor deste Sindicato por todas as empresas da categoria econômica,
pertencentes à nossa base territorial.
```

### Tabela informativa de valores
A tabela apresenta valores por enquadramento/porte, não apenas o valor individual do contribuinte:

```text
Valores a serem recolhidos até o vencimento de 17/11/2025

MICROEMPRESAS
(Faturamento bruto exercício anterior até 360.000,00 mil)
R$ 514,00

EMPRESAS DE PEQUENO PORTE
(Faturamento bruto exercício anterior de 360.000,00 mil até 4.800.000,00 milhões)
R$ 1.024,00

DEMAIS EMPRESAS
(Faturamento bruto exercício anterior acima de 4.800.000,00 milhões)
R$ 2.190,00

MEI - Microempreendedor Individual
(Faturamento bruto do exercício anterior até 81.000,00 mil)
R$ 259,00

AUTÔNOMOS, FEIRANTES e VENDEDORES AMBULANTES
(Somente inscritos na Prefeitura Municipal)
R$ 257,00
```

No SindG, essa tabela deve preferencialmente nascer de `contribution_rates` agrupadas por tipo/exercício/versão/porte quando possível. Textos como faturamento bruto podem exigir campos configuráveis por faixa ou texto livre no template.

### Texto após tabela
Exemplo legado:

```text
Após vencimento: até 30 dias 2% de multa e 1% de juros. Por mês subsequente de atraso, mais 1% de multa e 1% de juros.
Com o recolhimento da CONTRIBUICAO PATRONAL sua empresa tem Assistência do Sincomercio e acesso aos benefícios previstos na CCT, tais
como Adesão REPIS (Regime Especial de Pisos Salariais), negociação para autorização trabalho em dias e horários especiais, acordos para Banco
de horas, Certificado para abertura em Domingos e Feriados e outros. Portanto, é de fundamental importância o Recolhimento para garantir
recursos para ações consolidadas de representatividade. O Sincomércio Araraquara há mais de 60 anos representando o empresariado com
grandes conquistas a favor da classe empresarial. A Parceria com a Fecomércio-SP, órgãos Municipal, Estadual e Federal permite constante
trabalho em defesa do Comércio Varejista.
```

No SindG, percentuais oficiais de mora continuam vindo de `contribution_types.fine_percent` e `monthly_interest_percent`; esse texto é comunicação/instrução, não regra de cálculo.

### Bloco bancário
O trecho bancário inclui recibo/comprovante e ficha de compensação. Ele contém:

- logo e código FEBRABAN do banco, exemplo `756-0`;
- "Comprovante de Entrega";
- cedente/beneficiário;
- agência/código cedente;
- sacado;
- nosso número;
- vencimento;
- número do documento;
- espécie;
- valor do documento;
- motivos de não entrega;
- assinatura/data/entregador;
- local de pagamento;
- data do processamento;
- linha digitável;
- instruções de responsabilidade do cedente;
- escritório vinculado;
- exercício;
- desconto/abatimento, deduções, mora/multa, acréscimos, valor cobrado;
- CPF/CNPJ do sacado;
- código de baixa;
- autenticação mecânica/ficha de compensação.

Esse bloco deve seguir padrão bancário/FEBRABAN ou layout retornado pelo banco. O conteúdo de carta/informativo não deve quebrar a ficha bancária.

## Configuração por Tenant

Entregue parcialmente em 2026-05-15 via aba **Institucional > Boletos e Textos**.

Tabela `tenant_boleto_settings`:

| Campo | Finalidade |
| --- | --- |
| `tenant_id` | Tenant dono da configuração. |
| `primary_color` | Cor principal para cabeçalho/CTA. |
| `show_logo` | Exibe logo no topo. |
| `show_union_code` | Exibe código sindical. |
| `show_contribution_email` | Exibe e-mail de contribuições. |
| `header_note` | Texto institucional livre no cabeçalho. |
| `footer_text` | Rodapé institucional. |

Tabela `contribution_type_boleto_settings`:

| Campo | Finalidade |
| --- | --- |
| `tenant_id` | Tenant dono da configuração. |
| `contribution_type_id` | Tipo de contribuição. |
| `intro_text` | Texto antes da área de cobrança/tabela. |
| `late_payment_text` | Texto de multa/juros após vencimento. |
| `after_table_text` | Texto institucional após a área de valores. |
| `show_rates_table` | Reserva para exibir tabela CCT no boleto. |

Importante: `contribution_types.instruction_1..4` continuam sendo instruções curtas de cedente/banco. A carta/informativo longo deve ficar nessas tabelas novas.

## Variáveis úteis no template

- `{tenant_name}`
- `{tenant_cnpj}`
- `{tenant_codigo_sindical}`
- `{tenant_address}`
- `{tenant_phone}`
- `{tenant_fax}`
- `{tenant_site}`
- `{tenant_email}`
- `{tenant_contribution_email}`
- `{contribution_type}`
- `{exercise_year}`
- `{due_date}`
- `{company_name}`
- `{company_cnpj}`
- `{company_address}`
- `{accountant_name}`
- `{boleto_protocol}`
- `{nosso_numero}`
- `{amount_original}`
- `{balance_due}`

## Decisões

- O layout imprimível atual continua válido como fallback.
- O boleto por tenant deve ser implementado como template/view, não como HTML longo dentro do controller.
- A carta/informativo do sindicato deve ser configurável sem alterar código.
- O bloco bancário precisa ser tratado com mais rigidez que a carta institucional.
- PDF nativo pode ficar para fase posterior; HTML imprimível ainda atende o primeiro ajuste visual.

## Próxima Fase Sugerida

Extrair `renderSecondCopyHtml()` para templates e montar o layout Araraquara:

- `views/boletos/templates/default.php`;
- `views/boletos/templates/araraquara_legacy.php`;
- renderer dedicado para montar contexto do boleto;
- tabela real de valores da CCT dentro do informativo;
- configuração de `layout_key` quando houver mais de um layout operacional por tenant.
