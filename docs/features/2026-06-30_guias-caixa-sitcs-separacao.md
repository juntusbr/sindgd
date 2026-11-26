# 2026-06-30 — Aba Guias Caixa e Remoção do CNAB Genérico

## Objetivo

Separar claramente os dois fluxos bancários suportados no SindG:

- **Sicoob** → exclusivamente via API (OAuth2 + mTLS). Sem CNAB. Sem fallback manual.
- **Caixa Federal** → exclusivamente via SITCS CNAB240. Sem API direta.

Antes desta entrega, ambos os fluxos coexistiam em uma aba genérica chamada "Contingência CNAB", misturando remessas Sicoob com o fluxo SITCS da Caixa. A seção "Instruções Bancárias" (baixa/cancelamento por arquivo CNAB) também estava presente — inaplicável a ambos os provedores no estado atual.

## Decisão operacional

| Banco | Fluxo |
|---|---|
| Sicoob | API v3 (client_credentials + mTLS). Registro, consulta, alteração de vencimento e baixa por endpoint. |
| Caixa Federal | SITCS CNAB240. Geração local → lote → transmissão manual via Conexão Caixa/SM-EDI → retorno de pré-crítica/processamento quando disponibilizado pela Caixa → retorno D+1/Banco de Guias. |

A contingência CNAB genérica foi eliminada. A aba passou a ser **"Guias Caixa"**, dedicada 100% ao SITCS.

## Arquivos alterados

- **`views/pages/boletos.php`** — único arquivo com mudanças.

## Mudanças na UI

### Aba e botões
- Tab renomeado: `Contingência CNAB` → `Guias Caixa`
- Botão "Gerar guias" adicionado ao header da página (ao lado de "Gerar boletos"), condicionado a `$canManage && $hasCnab`. Visível apenas quando há contas Caixa SITCS configuradas.

### Seções dentro da aba Guias
| Antes | Depois |
|---|---|
| Remessas CNAB | Remessas de Guias SITCS |
| Retornos CNAB | Retorno D+1 / Banco de Guias |
| Instruções Bancárias | **Removida** |
| Conciliação CNAB | Conciliação de Guias |
| LOG de pré-crítica SITCS (dentro de Retornos) | **LOG de Pré-crítica** — card dedicado antes do Retorno D+1 |

### Labels
- `Conta bancária` → `Conta Caixa SITCS` em todos os selects da aba.
- `Gerar remessa` permanece como ação bancária; "lote" fica reservado para agrupamentos internos do SindG.

### Modal "Gerar Boletos"
- Filtra tipos de contribuição a `has_api_credentials === 1`.
- Se nenhum tipo com API estiver configurado, exibe toast e não abre o modal.
- Remove chamada duplicada ao `SindGBoletoGenerator.open()` (que conflitava com `openBatchModal()`).

### Modal "Gerar Guias" (reutiliza `#batchModal`)
- Acessível via botão "Gerar guias".
- Filtra tipos a `caixa_sitcs_enabled === 1`.
- Oculta o seletor "Forma de registro" (`#batchRegistrationModeRow`).
- Força `registration_mode = 'cnab'` via `form.dataset.forcedRegistrationMode` (lido em `submitBatch()`).
- Se nenhum tipo SITCS encontrado, exibe toast e não abre modal.

## Filtros JS

```js
// contas SITCS (antes era cnabAccounts = cnab_supported)
const sitcsAccounts = remittanceAccounts.filter(a => Number(a.caixa_sitcs_enabled || 0) === 1);

// esconder aba se não houver contas SITCS
if (sitcsAccounts.length === 0) {
    document.getElementById('tab-cnab-btn')?.closest('.nav-item')?.classList.add('d-none');
}
```

## Como usar o fluxo Guias Caixa SITCS

| Passo | Ação |
|---|---|
| 1 | Aba Guias → "Gerar guias": cria os boletos localmente (modo `cnab`) |
| 2 | Aba Guias → Remessas → "Gerar remessa": gera o arquivo CNAB240 |
| 3 | Copiar/transmitir o `.rem` pelo fluxo operacional da Caixa usado pelo sindicato (ex.: pasta `C:\Caixa\SITCS\Remessa` + Conexão Caixa/SM-EDI) |
| 4 | Aguardar arquivo/LOG real de pré-crítica/processamento da Caixa. Quando ele existir, importar em Aba Guias → LOG de Pré-crítica |
| 5 | Corrigir dados rejeitados e gerar nova remessa se necessário |
| 6 | Aba Guias → Retorno D+1 → "Importar retorno": aplica baixas |
| 7 | Divergências sem match automático aparecem em Conciliação de Guias |

### Observação operacional 2026-07-07 — SM-EDI

Nos arquivos copiados do ambiente da Caixa em `docs/docCAIXA_webservice`, os `.RET` encontrados até agora são espelhos/cópias das remessas enviadas, não arquivos reais de pré-crítica nem de processamento. O arquivo `~visaoCNAB4204.html` mostra "Arquivo é de um serviço inválido ou não suportado" no visualizador, mas embute o próprio CNAB enviado; isso indica limitação do visualizador para o serviço TCS/SITCS, não comprova rejeição bancária do lote.

O log mais recente do SM-EDI mostrou envio e armazenamento da remessa:

- arquivo local: `C:\Caixa\SITCS\Remessa\sindg_remessa_caixa_sitcs_cnab240_13_000005_20260707_221112.rem`;
- assunto EDI: `TCS.E1E63G.S2TCS.260707REM`;
- mensagem: `Menagem armazenada.`;
- sem arquivo recebido de pré-crítica/processamento até o material analisado.

Conclusão prática: a transmissão saiu, mas ainda não foi localizado retorno real da Caixa para nenhuma guia enviada. Até localizar esse retorno, não se deve importar como pré-crítica um arquivo que seja apenas a remessa espelhada.

## Atualização 2026-07-01 — Refinamento UX da aba Guias Caixa

### Botões header tab-aware

- `#newGuiasButton` começa com `d-none`; exibido ao entrar na aba Guias Caixa.
- `#newBatchButton` ("Gerar boletos") é ocultado ao entrar na aba Guias e restaurado ao voltar para Gestão de Boletos.
- Lógica via `shown.bs.tab` nos dois botões de tab.

### Modal de confirmação para "Gerar remessa"

- Botão "Ver elegíveis" removido do card "Remessas de Guias SITCS".
- `#eligibleRemittanceTable` / `#eligibleRemittanceBody` movidos para o modal `#remittanceConfirmModal`.
- Clicar "Gerar remessa" abre o modal: carrega os elegíveis, exibe a lista paginada e o total.
- O botão "Gerar remessa" no modal fica desabilitado até o fetch concluir; desabilitado também quando `total === 0`.
- Ao confirmar: fecha o modal e chama `generateRemittance()`.
- Ao trocar de conta no select, recarrega apenas `loadRemittances()` (histórico); elegíveis só são carregados ao abrir o modal.

### Conciliação de Guias colapsada por padrão

- Card "Conciliação de Guias" tem `#reconciliationCollapse` com `collapse` (fechado por padrão).
- Botão "Mostrar divergências" no card-header com `data-bs-toggle="collapse"`.
- "Atualizar" movido para dentro do collapse (visível apenas quando expandido).

## Pendências conhecidas
- Validação visual em tenant com conta Caixa SITCS habilitada (caixa_sitcs_enabled = 1).
- Validação visual em tenant só Sicoob (aba "Guias Caixa" deve ser escondida).
- Teste end-to-end do modal "Gerar guias" com tipos SITCS reais.
