# 2026-05-15 — Provisionamento automático de dados base no novo tenant

## Objetivo

Quando o SHZ Admin cria um novo sindicato, o sistema já provisiona
automaticamente os dados de referência que todo tenant precisa para operar,
eliminando a necessidade de configuração manual no primeiro acesso.

## O que é criado na criação do tenant

Tudo ocorre em uma única transação. Se qualquer INSERT falhar, o tenant inteiro
faz rollback — nenhum registro parcial é persistido.

### 1. Tenant + Admin + Limites (original)
| Tabela | O que insere |
|--------|-------------|
| `tenants` | Registro do sindicato (uuid, name, cnpj, subdominio, features) |
| `users` | Usuário Admin Sindicato com senha hasheada |
| `tenant_limits` | max_users, max_companies, subscription_expires_at |

### 2. Regimes tributários (seed automático)
| name |
|------|
| Simples Nacional |
| Indefinido |

Apenas os dois padrões universais. Cada tenant adiciona e nomeia os demais
conforme sua realidade (ex: "Normal", "Lucro Presumido", "Lucro Real").

**Decisão:** não pré-popular Lucro Presumido/Real porque o vocabulário varia por
sindicato — no sistema legado o tenant chamava de "Normal".

### 3. Bancos (seed automático)
| code_febraban | name |
|---------------|------|
| 001 | Banco do Brasil S.A. |
| 756 | Banco Cooperativo Sicoob S.A. |

Apenas os bancos com integração de API bancária ativa no SindG.
Outros bancos são adicionados pelo Admin via cadastro manual com lookup BrasilAPI.
Ver [[2026-05-15_bank-lookup-brasilapi]].

### 4. Portes de empresa (seed automático)
| acronym | name | display_order |
|---------|------|---------------|
| MEI | Microempreendedor Individual | 10 |
| ME | Microempresa | 20 |
| EPP | Empresa de Pequeno Porte | 30 |
| DEMAIS | Demais | 40 |
| INDEF | Indefinido | 900 |

Portes são categorias legais (LC 123/2006 + BNDES) — nomes universais, sem
variação por sindicato. Por isso todos os 5 são pré-populados. A ordem inicial
controla a sequência de impressão na tabela de valores do boleto.

## Arquivo alterado

`app/Controllers/ShzAdminController.php` — método de criação de tenant
(transação que existia para tenant + admin + limites, ampliada com os seeds).

## Tenants existentes

Não são afetados automaticamente. Para retroativo, executar script pontual de
INSERT para os tenants que ainda não possuem esses registros.

## Extensibilidade

Para adicionar novos dados ao provisionamento futuro, inserir dentro do bloco
`try` antes do `$pdo->commit()` no mesmo método, seguindo o padrão:

```php
$stmt = $pdo->prepare('INSERT INTO tabela (tenant_id, ...) VALUES (:tenant_id, ...)');
foreach ($itens as $item) {
    $stmt->execute(['tenant_id' => $tenantId] + $item);
}
```
