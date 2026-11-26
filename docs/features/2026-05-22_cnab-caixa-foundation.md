# Fundação CNAB Caixa 240

## Objetivo

Adicionar um segundo provider CNAB funcional/testado internamente ao SindG, cobrindo Caixa Econômica Federal/FEBRABAN `104` em modo fundação de contingência por arquivo.

## Arquivos principais

- `app/Banking/CaixaCnabProvider.php`
- `app/Services/CnabCaixa240Service.php`
- `app/Services/CnabCaixa240ReturnService.php`
- `app/Services/CnabCaixa240InstructionService.php`
- `tasks/test_cnab_caixa_contingency.php`
- `app/Banking/ProviderFactory.php`
- `app/Controllers/BoletoController.php`

## Regras

- `ProviderFactory::forCnab()` agora resolve:
  - `756` -> `SicoobCnabProvider`;
  - `104` -> `CaixaCnabProvider`;
  - `001` -> bloqueado até implementação/homologação CNAB BB.
- A aba CNAB de Boletos exibe contas `104` e `756` como contas com contingência por arquivo.
- A implementação Caixa é fundação validável. Homologação externa com convênio/arquivo real continua pendente.

## Validação

```bash
php -l app/Services/CnabCaixa240Service.php
php -l app/Services/CnabCaixa240ReturnService.php
php -l app/Services/CnabCaixa240InstructionService.php
php -l app/Banking/CaixaCnabProvider.php
php -l app/Banking/ProviderFactory.php
php -l app/Controllers/BoletoController.php
php -l tasks/test_cnab_caixa_contingency.php
php tasks/test_cnab_caixa_contingency.php
```

Resultado do teste: `22/22 OK`.

## Fora do escopo

- WebService SIGCB SOAP/XML.
- Homologação Caixa com arquivo real.
- Garantia de aceite bancário final sem contrato/convênio/carteira reais.
- CNAB Banco do Brasil.

