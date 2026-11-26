# Relatório 05 — Upload e download de arquivos

- Inventário: [`00-inventario.md`](./00-inventario.md)
- Índice consolidado: [`relatorio-auditoria.md`](./relatorio-auditoria.md)
- Estado: aguardando categorias anteriores.
- Prefixo estável de achados: `ARQ-` (a sequência começará em `ARQ-001`).

## Escopo

Uploads, downloads, documentos, anexos, comprovantes, importações, exportações e validação de conteúdo/caminhos de arquivo.

## Critério obrigatório para uploads

Este volume ainda não possui endpoint auditado. Quando a categoria for iniciada, cada upload deverá ser verificado, no mínimo, quanto a:

- allowlist server-side de extensões e tipos permitidos; extensão isolada não é controle suficiente;
- detecção do tipo real por assinatura/magic bytes (`finfo` ou equivalente) e, quando possível, abertura/parsing pelo decodificador específico do formato;
- coerência entre extensão, MIME detectado e estrutura interna, com rejeição de arquivos poliglotas, truncados ou malformados;
- rejeição ou sanitização específica de formatos ativos como HTML e SVG, inclusive scripts, event handlers, referências externas e conteúdo embutido;
- nomes gerados pelo servidor, limites de tamanho/dimensões/quantidade e proteção contra path traversal, sobrescrita e dupla extensão;
- armazenamento fora do webroot ou em origem isolada sem execução, com permissões mínimas e varredura antimalware quando aplicável;
- entrega com `Content-Type` seguro, `Content-Disposition: attachment` quando não houver renderização deliberada e `X-Content-Type-Options: nosniff`;
- autorização/tenant no upload e no download, logging sem conteúdo ou dados pessoais e política de retenção/eliminação.

O teste deve considerar XSS armazenado, execução server-side, arquivos poliglotas, conteúdo ativo servido no mesmo origin, bypass por MIME declarado pelo cliente e upload usado posteriormente por preview/download. A presença desses critérios aqui é uma regra de auditoria futura, não confirmação de que os endpoints atuais já os implementam.
