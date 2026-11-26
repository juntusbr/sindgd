# Template de Boleto Legado A4

## Objetivo
Implementar a primeira versão do layout de boleto compatível com o modelo usado pelo sindicato de Araraquara: cabeçalho institucional, carta/tabela de contribuição, comprovante de entrega e ficha de compensação em uma única página A4 imprimível.

## Entrega
- A página `GET /app/boletos/segunda-via/?id={id}&reference_date=YYYY-MM-DD` passa a usar o template `views/boletos/templates/legacy_a4.php`.
- `BoletoController` agora alimenta o template com dados institucionais do tenant, textos configurados em **Institucional > Boletos e Textos**, tabela de valores ativa da CCT, contribuinte, escritório, boleto, banco, conta, linha digitável e código de barras.
- Quando `boletos.codigo_barras` estiver preenchido, o template renderiza o código de barras no padrão Interleaved 2 of 5 em HTML/CSS.
- Quando `linha_digitavel`, `codigo_barras` ou Pix não estiverem disponíveis, o layout mantém o espaço operacional sem inventar dados bancários.
- A logo da ficha bancária vem do catálogo global da SHZ por FEBRABAN (`BankProviderRegistry::defaultLogoPath()`); em **Cadastros Base > Bancos** o tenant informa apenas FEBRABAN e nome.

## Decisões
- O boleto do SindG é tratado como template por experiência de impressão, não como HTML genérico dentro do controller.
- Os textos longos do topo continuam vindo das configurações institucionais; `instruction_1..4` permanecem como instruções curtas do cedente na ficha de compensação.
- A chamada `SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO` deixou de ser fixa no template e passou para `contribution_type_boleto_settings.bank_instruction_table_text`, editável em **Institucional > Boletos e Textos** por tipo de contribuição.
- A linha `Escritório: código - nome` não é texto configurável: ela vem automaticamente de `companies.id_contador -> accountants`, evitando que o operador grave informação dinâmica dentro do modelo de texto.
- Logos bancárias são governança global da SHZ: o tenant não edita a imagem do banco, e o template aplica a logo correta pelo código FEBRABAN.
- A tabela de valores impressa usa a versão ativa mais recente de `contribution_rates` do tipo/exercício.
- O HTML imprimível é a saída desta etapa; PDF nativo continua fora do escopo.

## Arquivos
- `app/Controllers/BoletoController.php`
- `views/boletos/templates/legacy_a4.php`
