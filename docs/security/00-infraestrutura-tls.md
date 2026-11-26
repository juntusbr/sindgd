# Verificação de infraestrutura TLS e cookies de sessão

- Data da verificação: 2026-08-13
- Escopo: arquivos versionados, variáveis de ambiente relacionadas, configuração Apache disponível neste host e defaults do PHP-FPM 8.3.
- Esta etapa não inclui auditoria de endpoints e não altera nenhuma configuração.

## Resumo executivo

| Controle | Evidência no repositório | Evidência neste host | Conclusão |
| --- | --- | --- | --- |
| Redirecionamento HTTP para HTTPS | Ausente nos `.htaccess`; `APP_BASE_URL` usa `https://`, mas não força transporte | Presente no vhost Apache habilitado de `sindgd.shz.com.br`, condicionado ao nome exato do host | Presente neste host para o hostname principal; produção e aliases precisam de confirmação manual |
| `Strict-Transport-Security` (HSTS) | Não encontrado | Não encontrado no vhost, configuração global habilitada ou include do Let's Encrypt inspecionados | Sem evidência de HSTS; tratar como ausente até confirmação em produção |
| Flag `Secure` no cookie de sessão | Configurada condicionalmente a `isset($_SERVER['HTTPS'])` no inicializador principal | Default do PHP-FPM não força `session.cookie_secure`; existem caminhos que chamam `session_start()` diretamente | Não é garantida para todos os caminhos; precisa de validação em produção e atenção a proxies/TLS termination |

## Fontes verificadas

- `.htaccess`
- `public/.htaccess`
- `storage/.htaccess`, `storage/certs/.htaccess` e `storage/csv_imports/.htaccess`
- `.env` e `.env.example`, consultando somente variáveis relacionadas ao transporte/cookie
- `app/Core/Session.php`
- `app/Core/Logger.php`
- `public/admin/shz/api-docs/index.php`
- `/etc/apache2/sites-enabled/sindgd.shz.com.br.conf`
- `/etc/apache2/sites-enabled/sindgd.shz.com.br-le-ssl.conf`
- `/etc/apache2/conf-enabled/`, módulos habilitados e `/etc/letsencrypt/options-ssl-apache.conf`
- `/etc/php/8.3/fpm/php.ini`, `conf.d/` e `pool.d/`

Não foram encontrados `Dockerfile`, arquivos Docker Compose ou configuração Nginx no repositório.

## 1. Redirecionamento forçado de HTTP para HTTPS

### Encontrado

Os `.htaccess` versionados contêm regras de roteamento, mas nenhuma regra que redirecione HTTP para HTTPS:

- `.htaccess:4-18`
- `public/.htaccess:5-13`

O vhost Apache habilitado neste host possui um listener em `*:80` e redirecionamento permanente:

```apache
RewriteEngine on
RewriteCond %{SERVER_NAME} =sindgd.shz.com.br
RewriteRule ^ https://%{SERVER_NAME}%{REQUEST_URI} [END,NE,R=permanent]
```

Evidência: `/etc/apache2/sites-enabled/sindgd.shz.com.br.conf:40-42`.

O vhost TLS em `*:443` usa certificado Let's Encrypt e aponta para o mesmo document root. Evidência: `/etc/apache2/sites-enabled/sindgd.shz.com.br-le-ssl.conf:2-15,48-50`.

O `.env` local e o `.env.example:2` definem `APP_BASE_URL` com esquema `https://`. Essa variável ajuda a gerar URLs, mas não impede que uma requisição HTTP alcance a aplicação e não substitui o redirecionamento no servidor/proxy.

### Limitações

- Os vhosts estão fora do repositório e podem não representar o servidor de produção.
- A condição do redirect cobre o nome exato `sindgd.shz.com.br`. Não é possível concluir pelo código se aliases, acesso por IP ou outros hostnames também são redirecionados.
- O teste HTTP em runtime neste host não pôde ser realizado porque não havia listener acessível em `127.0.0.1:80` durante a verificação.

Status: **presente na configuração deste host; não verificável em produção apenas pelo código**.

## 2. Header Strict-Transport-Security

### Encontrado

Nenhuma diretiva `Strict-Transport-Security` foi encontrada em:

- `.htaccess` e `public/.htaccess`;
- vhosts HTTP e HTTPS de `sindgd.shz.com.br`;
- configurações globais habilitadas do Apache;
- módulos habilitados do Apache;
- `/etc/letsencrypt/options-ssl-apache.conf`.

Também não existe configuração HSTS na aplicação PHP.

### Limitações

Um proxy reverso, balanceador, CDN ou WAF externo pode adicionar o header depois do Apache. Isso é **não verificável apenas pelo código e pelas configurações locais disponíveis**.

O teste de resposta HTTPS local não pôde ser realizado porque não havia listener acessível em `127.0.0.1:443` durante a verificação.

Status: **não encontrado; considerar ausente até confirmação manual em produção**.

## 3. Flag Secure nos cookies de sessão

### Fluxo principal da aplicação

O inicializador central configura o cookie antes de `session_start()`:

```php
session_set_cookie_params([
    'lifetime' => self::IDLE_TTL,
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => isset($_SERVER['HTTPS']),
]);
```

Evidência: `app/Core/Session.php:26-33`. O front controller chama esse inicializador em `public/index.php:171`.

Assim, no fluxo principal:

- `HttpOnly`: explicitamente habilitado;
- `SameSite`: explicitamente definido como `Lax`;
- `Secure`: habilitado somente quando a variável de servidor `HTTPS` existe.

Essa condição funciona comumente quando o Apache termina TLS diretamente. Ela não é uma garantia em ambientes onde TLS termina em proxy/CDN e o PHP recebe HTTP interno, especialmente porque não foi encontrada lógica que converta `X-Forwarded-Proto: https` em estado HTTPS confiável. Além disso, `isset()` considera qualquer valor existente, inclusive um eventual valor textual `off`.

### Caminhos que não usam o inicializador central

Foram encontradas chamadas diretas a `session_start()`:

- `public/admin/shz/api-docs/index.php:8` inicia sessão sem chamar `App\Core\Session::start()`;
- `app/Core/Logger.php:129-133` pode iniciar sessão diretamente como fallback ao obter o usuário atual.

O PHP-FPM 8.3 deste host não força os atributos por configuração global:

- `session.cookie_secure` está sem valor explícito, com default efetivo falso;
- `session.cookie_httponly` está vazio;
- `session.cookie_samesite` está vazio;
- `session.use_strict_mode = 0`.

Evidência: `/etc/php/8.3/fpm/php.ini:1393,1399-1400,1429-1438`. Não foram encontrados overrides correspondentes em `conf.d/` ou `pool.d/`.

Consequentemente, uma sessão nova iniciada pelo endpoint standalone de documentação — ou pelo fallback do logger antes do inicializador central — pode emitir cookie sem `Secure`, `HttpOnly` e `SameSite` sob os defaults inspecionados.

Status: **condicional no fluxo principal e não garantido em todos os caminhos**.

## Confirmações manuais necessárias em produção

1. Identificar a cadeia real de terminação TLS: CDN/WAF, balanceador, proxy reverso, Apache e PHP-FPM.
2. Listar todos os hostnames e aliases públicos e confirmar que cada resposta HTTP retorna `301` ou `308` para a mesma rota em HTTPS, sem servir conteúdo ou criar sessão antes do redirect.
3. Confirmar no HTTPS real a presença de `Strict-Transport-Security` em respostas `200`, redirects, erros e arquivos estáticos.
4. Registrar o valor exato de HSTS (`max-age`) e decidir formalmente se `includeSubDomains` e `preload` são seguros para todos os subdomínios antes de habilitá-los.
5. Fazer uma requisição sem cookies para `/login/` e verificar que todo `Set-Cookie` de sessão contém `Secure`, `HttpOnly` e `SameSite=Lax` (ou política deliberadamente mais restritiva).
6. Repetir a verificação em `/admin/shz/api-docs/`, porque essa página inicia a sessão fora do inicializador central.
7. Se houver terminação TLS antes do Apache/PHP, confirmar qual variável chega ao PHP (`HTTPS`, `REQUEST_SCHEME` ou header encaminhado) e se ela só pode ser definida por proxies confiáveis.
8. Conferir os valores efetivos do PHP-FPM de produção, não os do PHP CLI: `session.cookie_secure`, `session.cookie_httponly`, `session.cookie_samesite` e `session.use_strict_mode`.
9. Confirmar a configuração carregada pelo processo ativo (`apachectl -S`, includes efetivos, pool PHP-FPM e eventuais regras no provedor de borda).

Comandos de validação sugeridos no host de produção:

```bash
curl -sS -o /dev/null -D - http://HOST/login/
curl -sS -o /dev/null -D - https://HOST/login/
curl -sS -o /dev/null -D - https://HOST/admin/shz/api-docs/
```

Resultados esperados:

- HTTP: status `301` ou `308` e `Location: https://...` preservando caminho e query string;
- HTTPS: header `Strict-Transport-Security` em todas as respostas aplicáveis;
- sessão: `Set-Cookie: PHPSESSID=...; ...; Secure; HttpOnly; SameSite=Lax`.
