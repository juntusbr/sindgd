# Histórico: Boletos Legados de Contribuição Patronal sem Código de Barra

Registro de uma investigação de suporte (tenant 13, 2026-08-20) sobre boletos
de Contribuição Patronal (Sicoob) migrados do sistema antigo (SCVA) sem
`codigo_barras`/`linha_digitavel`. Não é uma feature nova — é o resultado de
uma investigação, mantido aqui para não se perder e evitar reabrir a mesma
apuração no futuro (ainda restam milhares de boletos na mesma situação).

## Problema Original

Boletos de Contribuição Patronal legados apresentavam `codigo_barras`
zerado (`000...0`) no SindG. Boletos de Contribuição Sindical, mesma
origem/migração, não têm esse problema.

## Investigação

1. **Checado no sistema de origem (SCVA)**: o campo `CODIGOBARRA` em
   `storage/imports/scva/raw/MOVIMENTACOES.csv` já vinha zerado para a
   maioria dos boletos `CLASSE=1` (Patronal) — **não foi perda na
   migração**. Levantamento completo do arquivo:

   | Classe | Total | Código de barra zerado |
   |---|---|---|
   | 1 — Patronal | 177.004 | 62.902 (35,5%) |
   | 2 — Sindical | 182.796 | 0 (0%) |

   Mesmo padrão confirmado depois em `boletos` (tabela do SindG, tenant 13,
   `protocol LIKE 'LEGADO-%'`): Sindical com 103.889 de 103.890 OK (o único
   problema é `LEGADO-351196`, cancelado desde 2017); Patronal com uma fração
   relevante zerada em todos os anos.

2. **Consulta direta à API do Sicoob** (`SicoobApiProvider::queryBoletoStatus()`,
   conta `bank_accounts.id=14`/tenant 13, convênio 784656 — confirmado ser o
   mesmo convênio já usado hoje pelo SindG, via `AGENCIAS.csv` do legado x
   `bank_accounts` atual, incluindo `next_batch_number` idêntico ao
   `SEQUENCIAL` legado). Objetivo: ver se o banco ainda tem o registro,
   mesmo sem o SCVA ter guardado o código de barra.

   Resultado: para o `nosso_numero` mais antigo testado (17/11/2025), o
   Sicoob respondeu HTTP 400, código `5002`:
   ```json
   {"mensagens":[{"mensagem":"Os dados do boleto informado não foram encontrados.","codigo":"5002"}]}
   ```
   Testando datas de vencimento progressivamente mais recentes, foi
   encontrado um corte: vencimentos até ~06/02/2026 retornam "não
   encontrado"; a partir de ~11/02/2026 o Sicoob passa a reconhecer o
   título. **Confirmado depois diretamente pelo tenant 13: o Sicoob mantém
   boleto registrado consultável por cerca de 90 dias**, independente de
   pago ou não — depois disso ele dá baixa automática no registro.

3. **Universo recuperável, no recorte testado** (Contribuição Patronal,
   exercício 2026, `status='open'`, legado, sem código de barra): de 5.479
   boletos, só 27 caíam dentro da janela de ~90 dias do Sicoob. Consultando
   os 27:
   - **4 vieram "Em Aberto"** (mesmo status do SindG) — código de barra e
     linha digitável reais recuperados e gravados em `boletos` (ids
     148106-148109, protocolos `LEGADO-487750` a `LEGADO-487753`).
   - **23 vieram "Baixado"** no Sicoob, mas continuavam `status='open'` no
     SindG. **Não é gap de conciliação/pagamento perdido** — é o mesmo
     comportamento de expiração dos 90 dias (baixa automática, pago ou
     não). Confirmado pelo tenant 13: quando isso acontece, o fluxo deles é
     receber via Pix ou excluir o boleto e gerar um novo.

## Correção Aplicada

Os 4 registros recuperados (`boletos.id` 148106, 148107, 148108, 148109)
tiveram `codigo_barras`/`linha_digitavel` atualizados via script direto
(`UPDATE boletos ... WHERE id = ... AND codigo_barras zerado/vazio`,
dentro de transação, tenant 13), **não pela tela** — portanto **sem
entrada correspondente em `audit_log`**. Registrado aqui para que, se
alguém notar esses 4 legados com código de barra real (diferente de todos
os outros ao redor), saiba a origem.

## Conclusão / Limitação Conhecida

- A grande maioria dos boletos Patronal legados zerados (milhares, fora da
  janela de ~90 dias) **não é recuperável** — nem o SCVA guardou o código,
  nem o Sicoob ainda tem o registro. Calcular o código manualmente não
  resolveria: mesmo com um número matematicamente válido, ele não
  corresponderia a um título vivo no banco.
- Não existe, hoje, nenhuma tela/ação no SindG para reemitir um boleto
  legado como título novo (ver `BoletoBankRegistrationService::registerGeneratedBoletos()`,
  que só atua em boletos com `nosso_numero IS NULL` — boleto legado já
  migra com `nosso_numero` preenchido, então nunca entra nesse fluxo).
- Boletos Sindicais legados não têm esse problema — o SCVA sempre capturou
  o código de barra corretamente para essa modalidade.

## Achado à parte (não corrigido, fora do escopo desta investigação)

`app/Banking/BankApiErrorTranslator.php:157-163` mapeia o código de erro
Sicoob `5002` genericamente para a categoria `processing_window`
("ainda está processando... tente novamente em alguns minutos"). Na
prática, `5002` também é usado pelo Sicoob para "não encontrado" (mensagem
real: *"Os dados do boleto informado não foram encontrados"*), que é uma
situação permanente, não transitória. A mensagem amigável atual pode
confundir suporte/usuário nesse cenário — vale exibir a mensagem raw do
banco junto da tradução amigável nas telas que usam esse código, ou
diferenciar por texto da mensagem além do código.
