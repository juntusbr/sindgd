# 2026-05-11 - Validação Unificada de CNPJ (IN RFB 2229/2024)

## Objetivo
Centralizar a lógica de validação e normalização de CNPJ em um único helper reutilizável, suportando o novo formato alfanumérico emitido a partir de julho/2026 (IN RFB 2229/2024), e eliminar as implementações divergentes que existiam nos três controllers de entrada de dados.

## Contexto: Mudança no Formato de CNPJ

A Receita Federal passará a emitir CNPJs com letras (`A–Z`) nas 12 primeiras posições a partir de julho/2026.

| Campo | Formato atual | Formato 2026+ |
|---|---|---|
| Raiz (posições 1–8) | `\d{8}` | `[A-Z0-9]{8}` |
| Ordem do estabelecimento (posições 9–12) | `\d{4}` | `[A-Z0-9]{4}` |
| DV (posições 13–14) | `\d{2}` (sem mudança) | `\d{2}` (sem mudança) |
| Algoritmo DV | mod-11, pesos 2–9 rotativos | mod-11, mesmo algoritmo, mas valores ASCII menos 48 (A=17…Z=42) |

CNPJs puramente numéricos antigos continuam válidos — a conversão ASCII menos 48 preserva dígitos 0–9 com o mesmo valor.

## Entrega

### `app/Support/Cnpj.php` (novo)
Helper final com dois métodos públicos:
- `Cnpj::validate(string $raw): bool` — valida formato (`[A-Z0-9]{12}\d{2}`) + rejeita sequências iguais + verifica os dois dígitos verificadores com mod-11 usando ASCII menos 48.
- `Cnpj::normalize(string $raw): string` — remove pontuação e retorna string 14-char em maiúsculas, sem validar.

### Controllers atualizados
| Arquivo | Mudança |
|---|---|
| `CompanyController` | `isValidCnpjFormat()` delegada para `Cnpj::validate()`; `normalizeCnpj()` já era compatível (mantida) |
| `EscritorioController` | Ramo CNPJ de `isValidDocument()` delegado para `Cnpj::validate()` |
| `CsvImportController` | Normalização com `Cnpj::normalize()`; validação com `Cnpj::validate()`; lookup map de duplicatas usa `Cnpj::normalize()` em vez de `preg_replace('/\D/', '')` |
| `ShzAdminController` | Criação de tenant (sindicato) passou a normalizar com `Cnpj::normalize()` e validar com `Cnpj::validate()` antes do INSERT |

### Providers bancários atualizados
| Arquivo | Mudança |
|---|---|
| `SicoobApiProvider` | `buildRegistrationPayload()` usa `Cnpj::normalize()` em vez de `preg_replace('/\D/', '')` — preserva letras em CNPJs alfanuméricos enviados à API |
| `BBApiProvider` | Mesma correção |

### `public/assets/js/cnpj_lookup.js` — validação client-side
Adicionada função `validateCheckDigits(clean)` espelhando o algoritmo PHP (ASCII menos 48, mod-11).

Fluxo revisado ao digitar 14 caracteres:

1. **Formato inválido** (`isValidFormat` falha) → `CNPJ inválido. Use 14 posições, com os 2 últimos caracteres numéricos.`
2. **Dígitos verificadores errados** (`validateCheckDigits` falha) → `CNPJ inválido — dígitos verificadores incorretos.` — **sem requisição à BrasilAPI**
3. **CNPJ alfanumérico válido** (dígitos OK, mas contém letras) → `CNPJ alfanumérico (novo formato 2026) — preenchimento automático não disponível. Preencha os dados manualmente.` — sem requisição à BrasilAPI; cadastro manual funciona normalmente
4. **CNPJ numérico válido** → consulta BrasilAPI normalmente
   - HTTP 404 → `CNPJ não encontrado na Receita Federal. Preencha os dados manualmente.`
   - Falha de rede → `Não foi possível consultar o CNPJ. Tente novamente ou preencha manualmente.`

## Comportamento para CNPJs Alfanuméricos (2026+)

| Camada | Comportamento |
|---|---|
| Frontend (input) | Aceita digitação; valida DV localmente; não consulta BrasilAPI; exibe aviso explicativo |
| Backend API (`/api/contribuintes/`, `/api/escritorios/`) | Aceita e persiste normalmente — `Cnpj::validate()` suporta o formato |
| Importação CSV | Aceita e valida da mesma forma que o numérico |
| Criação de tenant (`ShzAdminController`) | Aceita e valida |
| Providers bancários (Sicoob/BB) | Enviado à API do banco sem strip de letras — bancos deverão suportar o novo formato a partir de julho/2026 |

## Arquivos Principais
- `app/Support/Cnpj.php`
- `app/Controllers/CompanyController.php`
- `app/Controllers/EscritorioController.php`
- `app/Controllers/CsvImportController.php`
- `app/Controllers/ShzAdminController.php`
- `app/Banking/SicoobApiProvider.php`
- `app/Banking/BBApiProvider.php`
- `public/assets/js/cnpj_lookup.js`
