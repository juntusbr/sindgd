<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DOMDocument;
use DOMElement;
use DOMNode;
use PDO;

final class PrivacyNoticeService
{
    public function tableExists(?PDO $pdo = null): bool
    {
        $pdo = $pdo ?? Database::getInstance()->getConnection();

        try {
            $statement = $pdo->query("SHOW TABLES LIKE 'privacy_notice_templates'");
            return $statement !== false && $statement->fetchColumn() !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    public function noticeForTenant(array $tenant): array
    {
        $pdo = Database::getInstance()->getConnection();
        if (!$this->tableExists($pdo)) {
            return $this->defaultNotice('default');
        }

        $tenantId = (int) ($tenant['id'] ?? 0);
        if ($tenantId > 0) {
            $override = $this->tenantOverride($tenantId, $pdo);
            if ($override !== null && (int) ($override['status'] ?? 0) === 1) {
                $override['source'] = 'tenant';
                return $override;
            }
        }

        return $this->globalNotice($pdo);
    }

    /** @return array<string, mixed> */
    public function globalNotice(?PDO $pdo = null): array
    {
        $pdo = $pdo ?? Database::getInstance()->getConnection();
        if (!$this->tableExists($pdo)) {
            return $this->defaultNotice('default');
        }

        $statement = $pdo->prepare(
            "SELECT *
               FROM privacy_notice_templates
              WHERE scope = 'global'
                AND tenant_id IS NULL
              ORDER BY id DESC
              LIMIT 1"
        );
        $statement->execute();
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return $this->defaultNotice('default');
        }

        $row['source'] = 'global';
        return $row;
    }

    /** @return array<string, mixed>|null */
    public function tenantOverride(int $tenantId, ?PDO $pdo = null): ?array
    {
        if ($tenantId <= 0) {
            return null;
        }

        $pdo = $pdo ?? Database::getInstance()->getConnection();
        if (!$this->tableExists($pdo)) {
            return null;
        }

        $statement = $pdo->prepare(
            "SELECT *
               FROM privacy_notice_templates
              WHERE scope = 'tenant'
                AND tenant_id = :tenant_id
              LIMIT 1"
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function renderBody(string $bodyHtml, array $tenant, string $contactEmail, string $privacyUrl): string
    {
        $cityUf = trim((string) ($tenant['city'] ?? '') . '/' . (string) ($tenant['state'] ?? ''), '/');
        $site = (string) ($tenant['site'] ?? '');

        $tokens = array_map(static fn (string $value): string => htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        ), [
            '{tenant_name}' => (string) ($tenant['name'] ?? 'Sindicato'),
            '{tenant_document}' => $this->formatDocument((string) ($tenant['cnpj'] ?? '')),
            '{tenant_city_uf}' => $cityUf !== '' ? $cityUf : 'cidade/UF não informados',
            '{tenant_contact_email}' => $contactEmail !== '' ? $contactEmail : 'canal não informado',
            '{tenant_site}' => $site !== '' ? $site : 'site não informado',
            '{privacy_url}' => $privacyUrl,
            '{updated_at}' => date('d/m/Y'),
        ]);

        return $this->sanitizeBodyHtml(strtr($bodyHtml, $tokens));
    }

    public function sanitizeBodyHtml(string $html): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="sindg-sanitizer-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            return htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $root = $document->getElementById('sindg-sanitizer-root');
        if (!$root instanceof DOMElement) {
            return '';
        }
        $this->sanitizeChildren($root);

        $clean = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $clean .= $document->saveHTML($child) ?: '';
        }
        return $clean;
    }

    private function sanitizeChildren(DOMNode $parent): void
    {
        $allowed = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'a', 'blockquote'];
        $dropEntirely = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template'];

        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if (in_array($tag, $dropEntirely, true)) {
                $parent->removeChild($child);
                continue;
            }
            if (!in_array($tag, $allowed, true)) {
                $this->sanitizeChildren($child);
                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
                continue;
            }

            $href = $tag === 'a' ? trim($child->getAttribute('href')) : '';
            $title = $tag === 'a' ? trim($child->getAttribute('title')) : '';
            $target = $tag === 'a' ? trim($child->getAttribute('target')) : '';
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $child->removeAttribute($attribute->name);
            }
            if ($tag === 'a' && $this->isSafeNoticeHref($href)) {
                $child->setAttribute('href', $href);
                if ($title !== '') {
                    $child->setAttribute('title', $title);
                }
                if ($target === '_blank') {
                    $child->setAttribute('target', '_blank');
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            }
            $this->sanitizeChildren($child);
        }
    }

    private function isSafeNoticeHref(string $href): bool
    {
        if ($href === '' || str_starts_with($href, '//')) {
            return false;
        }
        if ($href[0] === '#' || $href[0] === '/') {
            return true;
        }
        $scheme = strtolower((string) parse_url($href, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https', 'mailto'], true);
    }

    public function formatDocument(string $document): string
    {
        $normalized = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $document) ?? '');
        if (strlen($normalized) !== 14) {
            return $document;
        }

        return substr($normalized, 0, 2) . '.'
            . substr($normalized, 2, 3) . '.'
            . substr($normalized, 5, 3) . '/'
            . substr($normalized, 8, 4) . '-'
            . substr($normalized, 12, 2);
    }

    /** @return array<string, mixed> */
    public function defaultNotice(string $source = 'default'): array
    {
        return [
            'id' => null,
            'scope' => 'global',
            'tenant_id' => null,
            'title' => $this->defaultTitle(),
            'body_html' => $this->defaultBodyHtml(),
            'status' => 1,
            'source' => $source,
            'updated_at' => null,
        ];
    }

    public function defaultTitle(): string
    {
        return 'Aviso público de tratamento de dados';
    }

    public function defaultBodyHtml(): string
    {
        return <<<'HTML'
<h2>Papéis no tratamento de dados</h2>
<p>O sindicato <strong>{tenant_name}</strong> é o controlador operacional dos dados usados para cadastro, arrecadação, cobrança, comunicação institucional e rotinas sindicais.</p>
<p>A <strong>SHZ/SindG</strong> atua como operadora da plataforma, responsável pela infraestrutura técnica, segurança, suporte, auditoria e evolução do sistema.</p>

<h2>Quais dados podem ser tratados</h2>
<p>O SindG pode tratar dados cadastrais, documentos, contatos, endereços, vínculos com escritórios, CNAEs, portes, regimes, boletos, pagamentos, relatórios, auditoria de acesso e comunicações enviadas pelo sindicato.</p>
<p>Dados financeiros e bancários são tratados como informações confidenciais de alto impacto e possuem controles adicionais de permissão, auditoria e mascaramento técnico.</p>

<h2>Finalidades</h2>
<ul>
    <li>Manter a base cadastral sindical e territorial.</li>
    <li>Gerar, registrar, imprimir, enviar e baixar boletos ou cobranças vinculadas ao sindicato.</li>
    <li>Emitir relatórios operacionais, financeiros e de prestação de contas.</li>
    <li>Apoiar comunicações institucionais, Mala Direta, etiquetas e atendimento ao contribuinte.</li>
    <li>Executar suporte técnico, auditoria, segurança e prevenção de inconsistências.</li>
    <li>Cumprir obrigações legais, contratuais, contábeis, bancárias e sindicais.</li>
</ul>

<h2>Bases legais prováveis</h2>
<p>O tratamento pode se apoiar, conforme o caso, em obrigação legal ou regulatória, execução de contrato ou convênio, legítimo interesse, exercício regular de direitos e atendimento de solicitações do titular. Comunicações não obrigatórias devem respeitar preferências de descadastro quando aplicável.</p>

<h2>Compartilhamento e integrações</h2>
<p>Dados podem ser compartilhados com bancos, provedores de e-mail, APIs públicas de consulta cadastral, CEP, feriados, infraestrutura técnica e equipe de suporte SHZ, sempre de acordo com a finalidade operacional e os contratos aplicáveis.</p>

<h2>Segurança</h2>
<p>O SindG utiliza isolamento por sindicato, controle de permissões, auditoria, criptografia de segredos, mascaramento em logs e restrição de acesso a dados financeiros e bancários. Ações de suporte e exportação devem ser rastreáveis.</p>

<h2>Direitos dos titulares</h2>
<p>O titular pode solicitar acesso, correção, informação sobre tratamento, oposição a comunicações não obrigatórias, bloqueio ou avaliação de exclusão quando juridicamente cabível. Solicitações devem ser encaminhadas ao canal de atendimento do sindicato: <strong>{tenant_contact_email}</strong>.</p>
<p>Alguns dados financeiros, contábeis, bancários ou de auditoria podem precisar ser preservados por obrigação legal, exercício regular de direitos ou segurança da operação.</p>

<h2>Descadastro de comunicações digitais</h2>
<p>E-mails de Mala Direta podem conter link de descadastro. O descadastro bloqueia novas campanhas digitais para aquele endereço, mas não impede comunicações obrigatórias relacionadas a cobrança, obrigações legais, segurança ou atendimento solicitado.</p>
HTML;
    }
}
