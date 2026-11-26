# 2026-08-17 — Tenant e seeder de demonstração para marketing

**Data:** 2026-08-17
**Status:** Entregue

## Contexto

A página https://shz.com.br/sindg/ descrevia o produto sem nenhuma imagem
real do sistema. Um mapeamento prévio identificou 7 telas vendáveis
(dashboard, arrecadação, relatórios, contribuintes, boletos, malling, REPIS)
e concluiu que os dados de bootstrap existentes (`DatabaseSeeder.php`) eram
insuficientes para prints ricos — poucas empresas, zero histórico de
boletos, zero variedade de cidades.

A regra inegociável deste trabalho: o tenant de demonstração nunca poderia
tocar tenants reais/sensíveis já existentes no banco de dev — em particular
o tenant 13 (cliente real com dados de operação, ver
`docs/features/2026-08-17_seeder-idempotency-fix.md`), o tenant 12 (também
parece um cliente real), o tenant 9 (homologação) e o tenant 40 (fixture da
auditoria de segurança em andamento na branch `fix/security-auth`).

## O que foi implementado

### Tenant `shz-marketing-demo`

Novo arquivo standalone `app/Database/Seeds/MarketingDemoSeeder.php` — não
reaproveita `DatabaseSeeder.php`, segue o mesmo estilo de script de bootstrap
sem framework/DI. Cria um tenant com:

- Subdomínio `shz-marketing-demo` (marcadamente "demo" — isso nunca aparece
  em tela, só em URLs/administração).
- Nome exibido "Sindicato do Comércio Varejista de Vale Dourado" — fictício,
  mas deliberadamente sem rótulo "demo"/"teste" no `name`, já que esse campo
  aparece nos cabeçalhos das próprias telas e o objetivo final é gerar
  screenshots apresentáveis.
- `uuid` gerado via `random_bytes()` (padrão `TenantProvisioningService::uuidV4()`),
  não um valor fixo hardcoded como o `DatabaseSeeder.php` legado usa.
- CNPJ com dígito verificador matematicamente válido (mesmo algoritmo de
  `app/Support/Cnpj.php::validate()`), raiz numérica começando em 99 —
  faixa não alocada pela Receita Federal, para reduzir ao mínimo qualquer
  coincidência com uma empresa real.

### Usuários

`admin@shzmarketingdemo.test` (`admin_sindicato`) e
`operador@shzmarketingdemo.test` (`operador_sindicato`), com uma senha forte
gerada em runtime via `random_int()`/`random_bytes()` — **não reutiliza a
senha padrão do `DatabaseSeeder.php`** nem depende de variável de ambiente
pré-definida. A senha em texto puro é impressa uma única vez no `STDOUT` ao
final da execução `--confirm` e nunca gravada em arquivo.

### Gate de segurança (fail-closed)

Exige `APP_ENV=development` **e** `SINDG_ALLOW_MARKETING_DEMO_SEEDING=true`
— variável própria, distinta de `SINDG_ALLOW_DEMO_SEEDING` (a do
`DatabaseSeeder.php`), para não criar um gatilho cruzado acidental. Depois de
resolver o `tenant_id`, uma asserção de defesa em profundidade confere que
ele não está na lista de tenants proibidos conhecidos (`9, 12, 13, 40`) e que
o subdomínio é exatamente `shz-marketing-demo`.

### Modo resumo (dry-run) obrigatório antes de popular

`php app/Database/Seeds/MarketingDemoSeeder.php` (sem `--confirm`) calcula e
imprime a contagem planejada por tabela — usando exatamente a mesma lógica
de construção de dados (`buildPlan()`) que a execução real consumiria — sem
abrir nenhuma transação de escrita. Só `--confirm` executa de verdade;
`--confirm --reset` apaga e repopula se o tenant já existir (nunca toca em
outro tenant).

### Dados populados (por módulo)

Ver `docs/security/marketing-demo-checklist.md` para a contagem final e o
checklist de pré-print. Resumo técnico dos pontos não óbvios:

- **Cidades/CNAEs/regimes/portes/bancos são tenant-scoped** (confirmado via
  migrations `010`, `011`) — cada tenant tem seu próprio conjunto, não há
  catálogo global para herdar. O seeder cria os seus.
- **Conta bancária sem credenciais de API**: `contribution_types.bank_account_id`
  é `NOT NULL`, então uma conta precisa existir — mas nenhuma credencial foi
  inserida para ela. Confirmado em `app/Banking/ProviderFactory.php::for()`
  que, sem credenciais utilizáveis, o provider Sicoob cai no fallback CNAB
  (nunca chama a API real) e BB/Caixa lançam exceção síncrona antes de
  qualquer I/O de rede. Isso torna seguro simular o cenário "erro bancário"
  (1 boleto com `bank_registration_method='api'`, `nosso_numero=NULL`) sem
  risco de uma chamada real, mesmo que `tasks/sync_api_boletos.php` seja
  rodado manualmente sobre este tenant.
- **REPIS é calculado contra o exercício 2025** (último fechado), não 2026
  (ainda em cobrança) — `RepisController` lê de uma tabela armazenada
  (`repis_authorizations`), não recomputa ao vivo, então o seeder insere as
  linhas refletindo a mesma lógica de `ComplianceService::evaluateRepis()`
  sobre os dados que ele mesmo semeou (porte permitido, cadastro completo,
  contribuição obrigatória paga no exercício-alvo). Calcular contra o
  exercício corrente (ainda com metade dos vencimentos no futuro) dava uma
  taxa de elegibilidade artificialmente baixa (~32%); contra 2025 deu 13/22
  (~59%), mistura mais realista e visualmente melhor.
- **Boletos**: desenho original (1 por empresa/tipo/ano-exercício, vencimento
  escalonado por empresa) foi reforçado na Fase C (ver seção própria abaixo)
  com um tipo de contribuição mensal, depois que o volume inicial se provou
  insuficiente para curvas de gráfico realistas.

### Achado colateral: gap de permissão pré-existente

`DatabaseSeeder::seedRolePermissions()` nunca deu `tenant.feature.repis` ao
papel `operador_sindicato` (só a `admin_sindicato`) — assimetria que já
existia no mapa de permissões, não introduzida por este trabalho. Na
prática, o usuário operador do tenant demo não consegue ver a tela REPIS.
Como o admin já cobre as 7 telas, isso não bloqueia o objetivo de marketing;
registrado aqui como possível follow-up separado, fora do escopo deste
seeder.

## Teste de regressão (primeira versão, 22 empresas)

Modo resumo rodado e revisado antes de qualquer escrita (contagem por
tabela, `tenant_id` prospectivo). Após aprovação, `--confirm` executado
contra o banco de dev: tenant criado com `tenant_id=160`. Verificação
pós-execução:

- Contagem real por tabela idêntica à contagem planejada no modo resumo.
- `repis_authorizations`: 13 elegíveis / 9 inelegíveis (bate com o resumo).
- `boletos`: 122 pagos, 17 abertos/vencidos, 9 cancelados, 1 parcial.
- Isolamento: `companies` dos tenants 9/12/13/40 com a mesma contagem de
  antes (117/1/23264/0); hash SHA-256 do registro do tenant 13 idêntico ao
  capturado no início do dia, antes de qualquer trabalho.

Um bug real foi encontrado e corrigido durante a primeira tentativa de
execução: `insertAccountants()` reutilizava o placeholder nomeado `:crc`
duas vezes na mesma instrução (`crc` e `crc_number`), inválido para uma
prepared statement real (não emulada) do PDO — gerou
`PDOException: Invalid parameter number`. A transação em torno de todo o
`persist()` reverteu corretamente (confirmado: zero linhas órfãs, contagem
de tenants inalterada) antes da correção e nova tentativa.

## Fase C — Reforço de volume/organicidade (2026-08-17, mesmo dia)

Depois de olhar as 7 telas de verdade com os 22 empresas/149 boletos
iniciais, ficou claro que os gráficos (linha de receita mês a mês, curva de
crescimento de contribuintes) não pareciam "orgânicos" — poucos pontos por
bucket mensal. O usuário também explicou uma regra de negócio real que o
desenho original não capturava: `exercise_year` não é um intervalo
calendário rígido — o sindicato mantém um exercício "ativo" até abrir o
próximo, então pagamentos tardios ("recuperação") e novas empresas que se
cadastram nesse meio-tempo continuam entrando no exercício correntemente
ativo, mesmo cruzando a virada do ano civil.

**Mudanças em `MarketingDemoSeeder.php`:**

1. `COMPANY_NAMES`: 22 → 62 empresas fictícias (mais densidade para os
   gráficos de território e crescimento de contribuintes).
2. Novo `CONTRIBUTION_TYPES[2]` com `periodicity='monthly'`
   ("Mensalidade Associativa") — 12 boletos/empresa/ano em vez de 1. É o
   principal alavancador de volume. Para satisfazer a constraint única
   `uq_boletos_generation_guard (tenant_id, company_id, contribution_type_id,
   exercise_year, contribution_rate_id)` (que não permite 12 boletos do
   mesmo (empresa, tipo, ano) com o mesmo `contribution_rate_id`),
   `insertContributionRates()` agora cria 12 "versões" de rate por ano para
   esse tipo (coluna `version` = mês), todas com a mesma alíquota/faixa —
   só a linha muda. `$rates` passou de `[typeIndex][year] => rate_id` para
   `[typeIndex][year][monthKey] => rate_id` (monthKey=0 para os tipos
   anuais, 1-12 para o mensal).
3. Cada empresa ganhou um `anniversary_month` fixo (independente do mês de
   registro). Para os dois tipos anuais, o vencimento do exercício N é
   calculado a partir desse aniversário; quando o aniversário cai em
   nov/dez, o `due_date` é lançado no ano civil N-1 (cobrança antecipada) —
   modela o efeito descrito pelo usuário ("pagando o 2026 ainda em 2025").
4. "Recuperação": para uma fração dos boletos anuais vencidos, `paid_at` é
   deslocado 60-150 dias além do `due_date` (capado em "hoje") em vez de
   ficar em aberto ou ser pago em poucos dias — modela pagamento tardio de
   quem só regularizou depois, possivelmente já no ano civil seguinte.
5. `registered_at` das empresas passou a variar por mês, não só por ano
   (curva de crescimento de contribuintes sem degraus artificiais).

**Execução**: como o tenant demo (então id=160) já existia sem nenhum dado
real misturado, a mudança foi aplicada via `--confirm --reset` — apaga e
repopula só esse tenant. O reset recria a linha de `tenants` do zero (não
preserva o id antigo), então o tenant final ficou com **`tenant_id=161`**
(160 não existe mais).

**Verificação pós-reset:**

- Contagens batendo com o resumo: 62 empresas, 168 `company_contribution_types`,
  56 `contribution_rates`, 62 `repis_authorizations`.
- **2.916 boletos**, status: 2.316 pagos, 379 em aberto/vencido, 111
  parciais, 110 cancelados.
- REPIS: 40 elegíveis / 22 inelegíveis (~65%, exercício 2025) — melhor
  mistura visual que os 13/22 (~59%) da primeira versão.
- **Distribuição mensal de pagamentos (query direta, não estimativa)**: 46
  meses consecutivos com dado, de 2022-11 a 2026-08, **nenhum mês vazio**,
  variando de 5 a 70 boletos e R$ 4.610 a R$ 24.446 por mês — cresce ao
  longo do tempo (mais empresas se acumulando) e cai nos últimos meses de
  2026 por serem ainda o presente/futuro do ambiente de dev (hoje =
  2026-08-17).
- Isolamento re-confirmado após o reset: tenants 9/12/13/40 com as mesmas
  contagens de antes; hash SHA-256 do tenant 13 idêntico ao capturado no
  início do dia — incluindo depois desta segunda execução.

## Arquivos

- `app/Database/Seeds/MarketingDemoSeeder.php` (novo, reforçado na Fase C)
- `docs/security/marketing-demo-checklist.md` (novo, atualizado na Fase C)
