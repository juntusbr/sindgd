# 2026-11-26 — Impressão em lote: somente sem e-mail elegível

## Contexto

Operadores de sindicatos com grande carteira de **escritório próprio** precisam separar cobrança digital da física: enviar boletos/guias por e-mail para quem tem destinatário válido e imprimir o restante para entrega postal. Antes, o envio em lote já ignorava quem não tinha e-mail, mas a impressão em lote usava os mesmos filtros cadastrais **sem** distinguir situação de e-mail.

## Resumo

Checkbox **“Somente sem e-mail elegível para envio”** nas ferramentas de impressão da aba **Boletos Sindical** e da aba **Guias SITCS**. A elegibilidade replica `BoletoEmailRecipientService` e as políticas de **Institucional → E-mail e SMTP → Template de e-mail de boleto** (destinatário contribuinte/escritório, cópia, políticas de e-mail).

## Entregue

- Query string / parâmetro `email_delivery=without_email` na rota `GET /app/boletos/impressao-lote/` (e na listagem auxiliar `GET /api/boletos/tools/print-list/`).
- `BoletoController::toolFilters()` aceita `without_email` e `with_email` (este último reservado para uso futuro; a UI expõe apenas “sem e-mail”).
- `BoletoController::applyToolPrintEmailFilter()`: filtra após a consulta SQL, com os mesmos campos usados no lote de e-mail.
- Limites de impressão:
  - Sem filtro de e-mail: até **100** boletos (comportamento anterior).
  - Com `without_email`: varre até **2.000** registros na ordenação escolhida e imprime até **100** sem destinatário elegível; repetir a ação para lotes seguintes na mesma ordenação.
- UI: checkboxes `#toolsPrintWithoutEmail` e `#toolsGuiasPrintWithoutEmail`; hints nas cards Ferramentas.
- Ajuda contextual (`page_help.js`), seção E-mail em Boletos e Guias.

## Fluxo operacional sugerido (escritório próprio)

1. Aplicar filtros (exercício, tipo, **escritório**).
2. **Enviar filtrados** por e-mail — modal mostra enviáveis vs ignorados.
3. Marcar **Somente sem e-mail elegível para envio** e **Imprimir lote filtrado** — entram aproximadamente os mesmos que aparecem como ignorados no passo 2 (desde que ainda estejam em aberto/parcial nos filtros).

## Arquivos alterados

- `app/Controllers/BoletoController.php`
- `views/pages/boletos.php`
- `public/assets/js/page_help.js`

## Atualização — plano de impressão em lotes (mesmo dia)

- **Imprimir lote filtrado** abre o modal **Impressão em lotes**, com contagem total, número de lotes (100 por lote) e situação impresso/pendente.
- Endpoints: `GET /api/boletos/tools/print-batches/`, `POST /api/boletos/tools/print-batch-mark/`, `POST /api/boletos/tools/print-batch-clear-marks/`.
- Impressão: `GET /app/boletos/impressao-lote/?batch_index=N&...` (índice zero-based).
- Marcações persistidas por tenant + hash dos filtros (`boleto_print_batch_marks`, migration `135_boleto_print_batch_marks.sql`).
- Sem filtro de e-mail: contagem ilimitada via `COUNT(*)`; impressão por `OFFSET`.
- Com filtro de e-mail: varre até 2.000 na ordenação; alerta `scan_capped` quando atingir o teto.

## Fora do escopo

- Aumentar o teto de 100 impressões por abertura de janela (cada lote continua com 100 páginas; o modal permite percorrer N lotes).
- Filtro “excluir já enviados por e-mail neste exercício” (exigiria cruzar `boleto_email_logs`).
- Filtro de situação de e-mail na listagem principal de boletos (permanece só na impressão).

## Validação manual

Ver roteiro abaixo (tenant 13 — Sincomercio Araraquara, escritório **ZZ- ESCRITA PROPRIA**) ou homologação equivalente.

### Pré-requisitos

- Login com permissão de boletos no tenant (ou Modo Suporte SHZ no tenant 13).
- SMTP do tenant configurado apenas se for testar envio de e-mail; a impressão filtrada não exige envio.

### Passos

1. **Financeiro → Boletos e Guias** → aba **Boletos Sindical**.
2. Filtros: **Exercício** e **Tipo** do lote em cobrança; **Escritório** = *ZZ- ESCRITA PROPRIA*; status em aberto (ou “Todos” com impressão limitada a aberto/parcial).
3. Clicar **Filtrar** e conferir que a lista retorna registros.
4. (Opcional) **Enviar filtrados** → abrir modal → anotar **Boletos que serão enviados** vs **Ignorados** (sem abrir disparo real, se preferir só prévia).
5. **Mostrar ferramentas** → marcar **Somente sem e-mail elegível para envio** → **Imprimir lote filtrado** (permitir pop-up).
6. Na janela de impressão, conferir o resumo “N boleto(s) preparado(s)” — deve ser ≤ 100 e coerente com ignorados do passo 4 (não precisa ser idêntico se status/lista mudou entre passos).
7. Desmarcar o checkbox e imprimir de novo: o total tende a ser **maior** (inclui quem tem e-mail).
8. Repetir passos 5–7 na aba **Guias SITCS** com os filtros equivalentes (banco 104 / tipos SITCS).

### Mensagens esperadas

- Com filtro ativo e nenhum elegível: *“Nenhum boleto em aberto/parcial sem e-mail elegível para envio foi encontrado nos filtros atuais.”*
- Sem filtro de e-mail: mensagem genérica anterior se a lista estiver vazia.

### Regressão rápida

- Cancelamento em lote **não** usa `email_delivery` (parâmetro ignorado na prática para essa ação).
- Ordenação da impressão inalterada em relação aos demais filtros.