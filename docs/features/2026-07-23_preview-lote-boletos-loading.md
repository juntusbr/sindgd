# Preview de contribuintes e loading modal na geração em lote de boletos

**Data:** 2026-07-23

## Motivação

O fluxo de geração em lote passou a incluir uma etapa de verificação prévia antes do registro bancário. O sindicato monta a CCT (tabela de valores por porte, vencimento, textos), gera os boletos em modo CNAB e confere se valores, vencimento e dados estão corretos — só então solicita o registro via API. Para isso, o modal de confirmação precisava mostrar a lista de contribuintes com os valores calculados antes de confirmar a geração.

Além disso, não havia nenhum feedback visual enquanto a geração ocorre, deixando o usuário sem saber se pode fechar a página.

## O que foi implementado

### Botão "Ver" no modal de confirmação

No modal "Gerar patronal / Gerar em lote", a linha "Boletos a gerar: N" ganhou um botão **Ver** que abre um sub-modal com duas seções:

**Serão gerados** — tabela paginada (25 por página) com:
- Contribuinte (razão social)
- CNPJ
- Valor estimado (em R$, calculado pela CCT ativa)
- Vencimento (data do formulário)
- CCT / Versão (identificação da tabela usada no cálculo)
- Escritório

**Ficaram de fora** — tabela paginada com:
- Contribuinte, CNPJ
- Situação (badge): Já gerado · Erro API · Cadastro inválido · Sem CCT
- Motivo detalhado (vindo do campo `reason` do diagnóstico)

Os dados vêm do endpoint `GET /api/boletos/generation-diagnostics/` com `per_page=500`, chamado durante a fase de verificação. O mesmo endpoint já era usado para checar `banking_invalid` — agora as linhas (`rows`) também são armazenadas e exibidas.

Para seleções específicas de contribuintes, o diagnóstico é chamado para todos e filtrado client-side pelas empresas selecionadas.

### Modal de loading na geração

Ao clicar "Confirmar e Gerar", um modal estático (sem fechar com Esc ou clique fora) é exibido imediatamente com o spinner e a mensagem:

> **Gerando boletos…**  
> Não feche esta página.

Para o caminho assíncrono (registro via API bancária), a mensagem muda para "Registrando na API bancária…" e o modal fecha quando o job finaliza.

## Arquivos modificados

| Arquivo | Mudança |
|---|---|
| `views/pages/boletos.php` | Estado `batchDiagnosticRows`; fetch enriquecido com `per_page=500`; fetch no caminho "específico"; botão "Ver"; função `showBatchPreview()`; HTML `#batchPreviewModal` e `#batchLoadingModal`; loading wired no Phase 2 |
| `app/Controllers/BoletoController.php` | `per_page` cap: `min(100, …)` → `min(500, …)` no método `generationDiagnostics()` |

## Endpoints relacionados

| Método | Path | Uso |
|---|---|---|
| `GET` | `/api/boletos/generation-diagnostics/` | Diagnóstico por empresa com status e valor calculado; agora aceita `per_page` até 500 |
| `POST` | `/api/boletos/generate/` | Geração efetiva — inalterado |
