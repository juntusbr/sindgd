# Ambiente operacional — SindG

## Produção, não sandbox

A instalação em **`/var/www/shzdev/sindG`**, publicada em **`https://sindgd.shz.com.br`** (sindGD), é **ambiente de produção**.

- Há **dados reais** de sindicatos, contribuintes, boletos, arrecadação e integrações bancárias.
- Alterações em código, banco, arquivos em `storage/` e tarefas CLI **impactam clientes em uso**.
- O nome do diretório (`shzdev`) **não** indica homologação; tratar sempre como produção.

## Ações que não devem ser tomadas neste ambiente

Sem autorização explícita do responsável operacional:

- **`DROP` / `TRUNCATE` / deletes em massa** ou migrations que apaguem ou reescrevam dados em produção.
- **`git reset --hard`**, **`git push --force`** em branches compartilhadas ou restauração de dump que sobrescreva o banco vivo.
- **Seeders ou scripts de demonstração** que limpem ou recriem tenants (`MarketingDemoSeeder`, provisionamento de teste, etc.) sem escopo fechado.
- **Testes bancários destrutivos** (cancelar/baixar boletos reais, remessas em produção, alterar vencimento em massa) fora de janela e conta acordadas — ver `docs/roadmap/atencao-homologacao-bancaria-producao.md`.
- **Exposição ou cópia** de segredos (`.env`, senhas de certificado, `APP_ENCRYPTION_KEY`, tokens) em documentação, tickets ou chats.
- **Reinícios ou mudanças de infra** (Apache/PHP-FPM, firewall, TLS) sem coordenação, quando o objetivo for “experimentar”.

## Boas práticas para desenvolvimento e automação (incl. agentes de IA)

1. Preferir **leitura, diagnóstico e diff mínimo**; validar impacto antes de gravar.
2. Migrations: revisar SQL; em dúvida, **backup** ou janela de manutenção; nunca assumir que “é só dev”.
3. Tarefas em `tasks/`: ler o cabeçalho do script; não rodar utilitários destrutivos ou de carga sem alvo e limite definidos.
4. Commits e deploy: seguir o fluxo do time; **não** commitar `.env` nem artefatos de certificado.

## Homologação local separada

Se no futuro existir ambiente de homologação **fora** deste host/caminho, documentar URL e credenciais em arquivo próprio e repetir este aviso lá com o rótulo **homologação**. Até lá, **sindGD = produção**.