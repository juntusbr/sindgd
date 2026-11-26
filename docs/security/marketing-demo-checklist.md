# Checklist — antes de tirar prints do tenant de demonstração

Tenant de marketing: `shz-marketing-demo` (tenant_id=161), criado em 2026-08-17
por `app/Database/Seeds/MarketingDemoSeeder.php`. Use esta lista antes de
capturar qualquer screenshot para https://shz.com.br/sindg/.

> O tenant já foi recriado uma vez neste mesmo dia (`--confirm --reset`, id
> anterior 160) para reforçar o volume/organicidade dos dados — ver Fase C em
> `docs/features/2026-08-17_marketing-demo-seeder.md`. O id 160 não existe
> mais; use sempre 161 como referência atual.

## 1. Isolamento confirmado

| tenant_id | nome/subdomínio | situação | dado compartilhado com o demo? |
|---|---|---|---|
| 9 | Teste de Homologação (`teste`) | homologação | Não — 117 empresas, nenhuma tocada |
| 12 | Sindicato dos Comerciários de São Paulo | cliente real | Não — 1 empresa, nenhuma tocada |
| 13 | Sindicato do Comércio Varejista de Araraquara | **cliente real, dados de operação** | Não — 23.264 empresas; hash SHA-256 do registro do tenant idêntico antes/depois de toda a sessão de trabalho de hoje (incluindo o reset do tenant demo) |
| 40 | Security Two Factor 73b7ca84bb26 | fixture da auditoria de segurança | Não — 0 empresas, nenhuma tocada |
| **161** | **shz-marketing-demo** | **tenant de demonstração (este)** | — |

Toda escrita do `MarketingDemoSeeder.php` é explicitamente filtrada por
`tenant_id = 161`. Nenhuma tabela global (`permissions`, `role_permissions`)
foi alterada — o seeder só leu essas tabelas para confirmar que a base de
permissões já existia.

## 2. O que foi criado (contagem real, pós-execução)

| Tabela | Qtd |
|---|---:|
| users | 2 (admin + operador) |
| cities | 10 (6 cidades SP + 4 MG, todas fictícias) |
| activities (CNAEs) | 12 |
| regimes | 4 |
| company_sizes | 5 |
| banks / bank_branches / bank_accounts | 1 / 1 / 1 (sem credenciais de API) |
| contribution_types | 3 (2 anuais + 1 mensal, "Mensalidade Associativa") |
| contribution_rates | 56 (2 tipos anuais × 4 exercícios + 1 tipo mensal × 4 exercícios × 12 "versões"/mês) |
| accountants / accountant_contacts | 5 / 5 |
| **companies** | **62** |
| company_contribution_types | 168 |
| **boletos** | **2.916** (2.316 pagos, 379 em aberto/vencido, 111 parciais, 110 cancelados) |
| bank_api_logs | 2 (erro simulado, sem chamada real) |
| mailing_email_templates | 2 |
| repis_allowed_company_sizes | 2 (ME, EPP) |
| repis_authorizations | 62 (**40 elegíveis / 22 inelegíveis**, exercício 2025) |

Histórico de boletos cobre **46 meses seguidos sem nenhum mês vazio**
(nov/2022 a ago/2026 — confirmado por query direta pós-execução), com o tipo
mensal sustentando o volume contínuo (5-70 boletos/mês, R$ 4,6k-24,4k/mês) e
os dois tipos anuais escalonados por "mês-aniversário" de cada empresa, com
parte dos vencidos pagos em atraso ("recuperação", podendo cruzar a virada do
ano civil — ver Fase C em `docs/features/2026-08-17_marketing-demo-seeder.md`
para o racional de negócio por trás disso) e 4 exercícios distintos com
pagamento (para o donut de receita por exercício ter fatias reais).

Cenários de diagnóstico deliberados, para realismo sem exagero:
- 1 empresa sem tabela de valores no exercício corrente → aparece como
  "Sem valor CCT" no card de diagnóstico de boletos.
- 1 empresa com cadastro incompleto (sem cidade/atividade/capital social) e
  sem boleto no exercício corrente → aparece como "Cadastro inválido"/"Sem
  boleto".
- 2 boletos com "erro bancário" simulado (sem nenhuma chamada real a banco —
  ver nota de segurança em `docs/features/2026-08-17_marketing-demo-seeder.md`).

## 3. Antes de tirar qualquer print

- [ ] **Faça logout de qualquer sessão `/admin/shz/*`** antes de abrir as
      telas do tenant demo. O painel interno SHZ lista tenants/clientes reais
      (incluindo os da tabela acima) — nenhum print deve incluir esse painel.
- [ ] Confirme que está logado como `admin@shzmarketingdemo.test` (ou
      `operador@shzmarketingdemo.test` — mas o operador **não vê a tela
      REPIS**, gap de permissão pré-existente no `DatabaseSeeder.php`, use o
      admin para esse screenshot específico).
- [ ] Revise visualmente cada uma das 7 telas atrás de qualquer texto de
      placeholder óbvio que tenha escapado da geração de dados (ex:
      "teste123", "lorem ipsum", "TODO", "undefined", valores `0`/vazios
      inesperados).
- [ ] Confirme que o nome do tenant exibido no cabeçalho das telas é
      "Sindicato do Comércio Varejista de Vale Dourado" — não deve aparecer
      nenhum rótulo "demo"/"teste" na tela (isso fica só no subdomínio
      técnico, que não é exibido nas telas internas).
- [ ] Depois da sessão de prints: troque a senha de `admin@shzmarketingdemo.test`
      (a senha atual foi impressa uma única vez no terminal durante a
      execução do seeder e não fica salva em nenhum arquivo).

## 4. Referências

- Seeder: `app/Database/Seeds/MarketingDemoSeeder.php`
- Documentação técnica completa: `docs/features/2026-08-17_marketing-demo-seeder.md`
- Correção de segurança relacionada (pré-requisito): `docs/features/2026-08-17_seeder-idempotency-fix.md`
