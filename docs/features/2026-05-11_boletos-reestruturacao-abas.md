# 2026-05-11 - Reestruturação da Página de Boletos em Abas

## Motivação

Com as APIs Sicoob e BB em operação (Fases 15F–15L), o operador usa 90% do tempo apenas nos Filtros e na Tabela de Boletos. Os quatro blocos de CNAB (Remessas, Instruções, Retornos, Conciliação) ficavam empilhados verticalmente abaixo da tabela, causando ruído visual e carregamento de dados desnecessário a cada acesso.

## O que mudou

### Estrutura em duas abas

| Aba | Conteúdo | Uso |
|---|---|---|
| **Gestão de Boletos** (padrão) | Filtros + Tabela + ações API (sincronizar, baixar, cancelar, 2ª via, gerar lote) | Diário — fluxo principal via API |
| **Contingência CNAB** | Remessas · Instruções Bancárias · Retornos · Conciliação | Excepcional — API indisponível ou banco sem integração (ex.: Caixa) |

A aba "Contingência CNAB" só é renderizada se o usuário tiver pelo menos uma das permissões:
`boletos.remittance`, `boletos.instructions`, `boletos.return` ou `boletos.reconcile`.

Usuários sem nenhuma dessas permissões não veem abas — a tabela aparece diretamente, sem ruído.

### Lazy loading dos dados CNAB

Antes, `DOMContentLoaded` disparava em paralelo:
- `refreshRemittancePanel()` + `refreshInstructionPanel()` + `loadReturns()` + `loadReturnDivergences()`

Agora esses fetches só ocorrem quando o operador abre a aba "Contingência CNAB" pela primeira vez (`shown.bs.tab`). Reaberturas subsequentes não refazem os fetches (flag `cnabLoaded`).

A aba de Gestão continua carregando `loadFormData()` + `loadBoletos()` imediatamente.

## Justificativa de manter o CNAB

O sistema é API-first. O CNAB é o estepe operacional: se o servidor do banco entrar em manutenção ou se um banco ainda não tiver integração API, o Sindicato não para de arrecadar — gera a remessa CNAB pela Aba 2 e o banco processa pelo canal legado.

## Atualização 2026-06-30/2026-07-07 — Guias Caixa

A antiga aba **Contingência CNAB** foi substituída, no fluxo operacional atual, pela aba **Guias Caixa** quando houver conta Caixa SITCS habilitada. Sicoob segue exclusivamente via API; baixa/cancelamento e alteração de vencimento de boletos API são enviados ao banco antes de qualquer alteração local.

O CNAB genérico e as instruções bancárias por arquivo deixaram de ser o caminho operacional diário. Para Caixa SITCS, o sistema gera o lote CNAB240 de guias; a transmissão ocorre fora do SindG pelo Conexão Caixa/SM-EDI, e o SindG importa apenas retornos reais de pré-crítica/processamento ou D+1/Banco de Guias quando a Caixa disponibilizar.

## Arquivos Modificados

- `views/pages/boletos.php`
