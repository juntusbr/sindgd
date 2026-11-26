# Atenção: Rotas Amigáveis, `.htaccess` e 404 Personalizado

## Contexto

O SindG já possui tratamento interno para rotas inexistentes:

- `app/Core/Router.php` possui `Router::notFound()`.
- `public/index.php` registra handler 404 para diferenciar:
  - páginas web: renderiza `views/errors/404.php`;
  - APIs/webhooks: retorna JSON controlado com `success=false`.
- `public/erro/404/index.php` existe como fallback visual para `ErrorDocument` do Apache.
- `.htaccess` e `public/.htaccess` já apontam `ErrorDocument 404 /erro/404/`.

Mesmo assim, no domínio real `https://sindgd.shz.com.br`, uma rota inexistente ainda pode retornar a tela crua do Apache:

```text
Not Found
The requested URL was not found on this server.
Apache/2.4.66 (Debian) Server at sindgd.shz.com.br Port 443
```

Isso indica que a requisição não está chegando ao front controller do SindG ou que o VirtualHost não está respeitando o `.htaccess`.

## Diagnóstico Atual

O ambiente está usando `DocumentRoot /var/www/shzdev/sindG/public/`, mas o VirtualHost não expõe no arquivo habilitado a regra de diretório com `AllowOverride All`.

Com isso:

- o Apache pode ignorar o `public/.htaccess`;
- rotas inexistentes morrem no Apache antes de chegar em `public/index.php`;
- o `ErrorDocument 404 /erro/404/` definido no `.htaccess` pode não ser aplicado;
- endpoints sem diretório físico ainda podem exigir workaround com pastas `public/.../index.php`.

## Configuração Necessária no Apache

Aplicar no VirtualHost HTTP e principalmente no SSL:

- `/etc/apache2/sites-enabled/sindgd.shz.com.br.conf`
- `/etc/apache2/sites-enabled/sindgd.shz.com.br-le-ssl.conf`

Trecho recomendado:

```apache
DocumentRoot /var/www/shzdev/sindG/public/
ErrorDocument 404 /erro/404/

<Directory /var/www/shzdev/sindG/public/>
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
```

Depois validar e recarregar:

```bash
apachectl configtest
systemctl reload apache2
```

Alternativa aceitável: em vez de depender de `.htaccess`, mover as regras de rewrite diretamente para o VirtualHost, desde que todas as rotas amigáveis sejam encaminhadas para `public/index.php`.

## Precisa Ajustar as Rotas do `index.php` Depois?

Em princípio, não.

O `public/index.php` já está preparado para:

- responder rota web inexistente com 404 personalizado;
- responder rota API inexistente com JSON;
- registrar `Route not found` no log técnico;
- manter rotas reais sem exigir cadastro de uma rota coringa por página.

O que poderá ser feito depois da correção do Apache:

- remover gradualmente diretórios físicos que existem apenas como workaround de `AllowOverride None`;
- revisar endpoints criados com query string por limitação do Apache;
- retestar `POST`, `PUT`, `PATCH` e `DELETE` em rotas sem diretório físico;
- validar que chamadas sem barra final não geram redirects problemáticos.

Esses ajustes são limpeza técnica futura, não pré-requisito para o 404 personalizado funcionar.

## Testes de Aceite

Após aplicar o vhost:

```bash
curl -i https://sindgd.shz.com.br/app/rota-inexistente/
curl -i https://sindgd.shz.com.br/admin/shz/rota-inexistente/
curl -i https://sindgd.shz.com.br/api/rota-inexistente/
curl -i https://sindgd.shz.com.br/erro/404/
```

Resultados esperados:

- `/app/rota-inexistente/`: HTTP 404 com HTML do SindG, não página genérica do Apache.
- `/admin/shz/rota-inexistente/`: HTTP 404 com HTML do SindG.
- `/api/rota-inexistente/`: HTTP 404 com JSON `{"success":false,...}`.
- `/erro/404/`: HTTP 404 com fallback visual do SindG.
- Nenhuma resposta deve exibir versão do Apache, path físico, stack trace ou tela `Not Found` genérica.

## Status

Pendente de permissão operacional no servidor.

Tentativa de alteração direta nos arquivos de `/etc/apache2/sites-enabled/` falhou por falta de permissão do usuário atual. A correção deve ser aplicada por alguém com acesso root/operacional ao Apache.
