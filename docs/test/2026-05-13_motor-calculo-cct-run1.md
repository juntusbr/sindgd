# Motor de Cálculo CCT — Run 1 (2026-05-13)

**Executor:** `tasks/test_calculation_strategies.php`  
**Ambiente:** banco local de homologação  
**Tenant:** `9` — Teste de Boleto  
**Modo:** transacional, com `ROLLBACK` ao final  

---

## Objetivo

Validar os cenários de cálculo que ainda não tinham sido exercitados na homologação bancária 15K. Até então, a geração real de boletos havia usado apenas `fixed_by_size`; este run cobre o motor financeiro antes de chamar Sicoob/BB.

---

## Comando

```bash
php tasks/test_calculation_strategies.php --tenant 9 --year 2034
```

O script cria tipos, faixas e contribuintes temporários dentro de uma transação e desfaz tudo no final. Não chama API bancária e não deixa massa permanente.

---

## Resultado

```text
[OK] Progressivo aplica valor mínimo
[OK] Progressivo calcula faixa intermediária
[OK] Progressivo aplica teto máximo
[OK] Capital em lacuna retorna sem cálculo
[OK] Taxa bancária compõe valor quando habilitada
[OK] Valor fixo por porte permanece válido
[OK] Encargos de mora calculam multa fixa e juros pro-rata

Resumo: 7/7 OK, 0/7 FAIL
```

---

## Cenários Cobertos

| Cenário | Resultado | Observação |
|---|---|---|
| `progressive` com valor abaixo do mínimo | OK | Aplica `min_amount` |
| `progressive` com capital em faixa intermediária | OK | Calcula `capital_social * aliquot + add_amount` |
| `progressive` com teto | OK | Aplica `max_amount` |
| capital em lacuna de faixa | OK | Retorna sem cálculo, evitando boleto indevido |
| `include_bank_fee = 1` | OK | Soma `bank_accounts.boleto_fee` ao valor calculado |
| `fixed_by_size` | OK | Mantém valor fixo por porte |
| multa/juros | OK | Multa fixa + juros pro-rata mensal/30 |

---

## Observação de Schema

Durante o teste foi identificada uma divergência entre a migration histórica `012_contribution_rules.sql` e o schema real:

- a migration original documentava `contribution_types.code`;
- a tabela atual não possui essa coluna;
- os controllers atuais também não usam `code`.

O script foi ajustado para detectar a existência da coluna e funcionar com o schema real. Essa divergência deve ser tratada em uma revisão futura de documentação/schema, sem impacto no cálculo atual.

---

## Conclusão

O motor de cálculo está validado para as duas estratégias atualmente disponíveis:

- `progressive`;
- `fixed_by_size`.

Também ficam validados mínimo, máximo, gaps, taxa bancária e encargos de mora.

Próximo passo recomendado: gerar boleto end-to-end com um tipo `progressive`, confirmando persistência em `boletos.amount_original` e, depois, envio para provider bancário.
