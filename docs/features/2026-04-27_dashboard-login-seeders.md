# 2026-04-27 - Dashboard, Login e Seeders

## Objetivo
Transformar o esqueleto inicial em uma vitrine navegavel para validacao do supervisor, com dados de teste, autenticacao, dashboard visual e identidade Sincomercio.

## Entregas
- Seeder em `app/Database/Seeds/DatabaseSeeder.php`.
- Login Tabler em `views/auth/login.php`.
- Autenticacao em `app/Controllers/AuthController.php`.
- Dashboard com cards e ApexCharts em `views/pages/Dashboard.php`.
- CSS customizado em `public/assets/css/style.css`.
- Protecao de sessoes em `app/Controllers/Controller.php`.
- Compatibilidade Apache sem `AllowOverride All` por diretorios fisicos em `public/`.

## Dados de teste
Tenant:
- `Sincomercio Araraquara`

Usuarios:
- Super Admin de demonstração: `superadmin@sincomercio.test`; a senha deve ser fornecida fora do repositório por `SINDG_SEED_SUPER_ADMIN_PASSWORD`.
- Admin Sindicato de demonstração: `admin@sincomercioararaquara.test`; a senha deve ser fornecida fora do repositório por `SINDG_SEED_TENANT_ADMIN_PASSWORD`.
- O seeder falha fechado fora de `APP_ENV=development`, exige `SINDG_ALLOW_DEMO_SEEDING=true` e recebe também a senha do operador por `SINDG_SEED_TENANT_OPERATOR_PASSWORD`.

Contribuintes:
- Aurora Modas Comercio Ltda: Simples Nacional.
- Mercantil Santa Lucia S.A.: Lucro Presumido.
- Noroeste Distribuidora de Alimentos Ltda: Lucro Real.

As senhas sao geradas com `password_hash`.

## Rotas
- `GET /login/`: tela de login.
- `POST /auth/login/`: autenticacao JSON.
- `POST /logout/`: exige sessão e token CSRF, expira o cookie e encerra a sessão.
- `GET /app/dashboard/`: dashboard do tenant.
- `GET /admin/shz/`: dashboard SHZ.
- `GET /api/dashboard/stats/`: metricas do dashboard.
- `GET /users/`: gestao de usuarios.
- `GET /api/users/`: listagem de usuarios.
- `POST /api/users/`: criacao de usuario.
- `GET /api/tenants/`: tenants ativos.

## Decisoes tecnicas
- As rotas internas usam barra final porque o Apache atual esta com `AllowOverride None`; isso evita redirect em `POST`.
- Foram criados shims fisicos em `public/login/`, `public/auth/login/` e `public/api/...` para encaminhar ao front controller mesmo sem rewrite por `.htaccess`.
- Nota posterior: o redirecionador `/dashboard/` foi removido; o login retorna diretamente `/admin/shz/` ou `/app/dashboard/`.
- O dashboard calcula valores demonstrativos a partir de `companies` enquanto ainda nao existem tabelas financeiras/certificados.
- O grafico de crescimento de tenants aparece apenas para `super_admin`.

## Apache
O ideal em producao e manter o `DocumentRoot` em `public/` e permitir rewrite por `.htaccess`:

```apache
DocumentRoot /var/www/shzdev/sindG/public

<Directory /var/www/shzdev/sindG/public/>
    AllowOverride All
    Require all granted
</Directory>
```

Enquanto isso nao for aplicado, os shims fisicos mantem a aplicacao navegavel.

## Validacao realizada
- `php -l` nos arquivos PHP alterados.
- Seeder executado com sucesso.
- `https://sindgd.shz.com.br/login/` validado com `200 OK`.
- `POST https://sindgd.shz.com.br/auth/login/` validado com sucesso.
