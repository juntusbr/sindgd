<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Security\CredentialService;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Services\SmtpMailerService;
use PDO;

final class TenantModuleController extends Controller
{
    public function companies(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_EMPRESAS);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'empresas')) {
            return;
        }

        $this->render('pages/companies.php', [
            'title' => 'Contribuintes',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function regions(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_REGIONS);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'regions')) {
            return;
        }

        $this->render('pages/regions.php', [
            'title' => 'Regiões',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function regionsList(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_REGIONS, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'regions', true)) {
            return;
        }

        $this->respond(true, [
            ['nome' => 'Centro', 'uf' => 'SP', 'status' => 'Ativa'],
            ['nome' => 'Norte', 'uf' => 'SP', 'status' => 'Ativa'],
        ], 'Regiões carregadas.');
    }

    public function cnaes(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CNAES);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'cnaes')) {
            return;
        }

        $this->render('pages/cnaes.php', [
            'title' => 'CNAEs',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function cnaesList(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CNAES, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'cnaes', true)) {
            return;
        }

        $rows = Database::getInstance()->getConnection()
            ->prepare('SELECT id, cnae_code AS codigo, description AS descricao, status FROM activities WHERE tenant_id = :tid ORDER BY cnae_code ASC');
        $rows->execute(['tid' => $this->tenantId($user)]);
        $items = $rows->fetchAll(PDO::FETCH_ASSOC);

        foreach ($items as &$row) {
            $row['status'] = $row['status'] ? 'Ativo' : 'Inativo';
        }

        $this->respond(true, $items, 'CNAEs carregados.');
    }

    public function cnaesStore(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CNAES, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'cnaes', true)) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $code    = trim((string) ($payload['codigo'] ?? ''));
        $desc    = trim((string) ($payload['descricao'] ?? ''));

        if ($code === '' || !preg_match('/^\d{2}\.\d{2}-\d-\d{2}$/', $code)) {
            $this->respond(false, [], 'Código CNAE inválido. Use o formato 00.00-0-00.', 422);
            return;
        }

        if ($desc === '') {
            $this->respond(false, [], 'Descrição é obrigatória.', 422);
            return;
        }

        $status = (string) ($payload['status'] ?? 'Ativo') === 'Ativo' ? 1 : 0;
        $tid    = $this->tenantId($user);
        $pdo    = Database::getInstance()->getConnection();

        $check = $pdo->prepare('SELECT id FROM activities WHERE tenant_id = :tid AND cnae_code = :code LIMIT 1');
        $check->execute(['tid' => $tid, 'code' => $code]);

        if ($check->fetch()) {
            $this->respond(false, [], 'Este CNAE já está cadastrado.', 409);
            return;
        }

        $pdo->prepare('INSERT INTO activities (tenant_id, cnae_code, description, status) VALUES (:tid, :code, :desc, :status)')
            ->execute(['tid' => $tid, 'code' => $code, 'desc' => $desc, 'status' => $status]);

        $this->respond(true, [], 'CNAE cadastrado com sucesso.');
    }

    public function cnaesUpdate(array $params = []): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CNAES, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'cnaes', true)) {
            return;
        }

        $id = (int) ($params['id'] ?? $_GET['id'] ?? 0);

        if ($id <= 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $desc    = trim((string) ($payload['descricao'] ?? ''));

        if ($desc === '') {
            $this->respond(false, [], 'Descrição é obrigatória.', 422);
            return;
        }

        $status = (string) ($payload['status'] ?? 'Ativo') === 'Ativo' ? 1 : 0;
        $tid    = $this->tenantId($user);

        $affected = Database::getInstance()->getConnection()
            ->prepare('UPDATE activities SET description = :desc, status = :status WHERE id = :id AND tenant_id = :tid');
        $affected->execute(['desc' => $desc, 'status' => $status, 'id' => $id, 'tid' => $tid]);

        if ($affected->rowCount() === 0) {
            $this->respond(false, [], 'CNAE não encontrado.', 404);
            return;
        }

        $this->respond(true, [], 'CNAE atualizado com sucesso.');
    }

    public function contributionTypesList(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CONTRIBUTION_TYPES, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'contribution_types', true)) {
            return;
        }

        $this->respond(true, [
            ['tipo' => 'Contribuição Sindical Patronal', 'periodicidade' => 'Anual', 'ativo' => true],
            ['tipo' => 'Contribuição Assistencial', 'periodicidade' => 'Mensal', 'ativo' => true],
        ], 'Tipos de contribuição carregados.');
    }

    public function boletos(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_BOLETOS);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'boletos')) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_BOLETOS_VIEW);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $emailSettingsStmt = Database::getInstance()->getConnection()->prepare(
            'SELECT default_subject, intro_text, email_recipient,
                    company_email_policy, accountant_email_policy, include_company_copy
             FROM tenant_boleto_email_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $emailSettingsStmt->execute(['tenant_id' => $tenantId]);
        $emailRow = $emailSettingsStmt->fetch(\PDO::FETCH_ASSOC);
        $boletoEmailDefaults = $emailRow !== false ? $emailRow : [
            'default_subject' => 'Boleto de Contribuição — Vcto {vencimento}',
            'intro_text'      => null,
            'email_recipient' => 'company',
            'company_email_policy' => 'email_1',
            'accountant_email_policy' => 'primary',
            'include_company_copy' => 0,
        ];

        $this->render('pages/boletos.php', [
            'title'               => 'Guias e Boletos',
            'user'                => $user,
            'panel'               => 'tenant',
            'theme'               => 'light',
            'boletoEmailDefaults' => $boletoEmailDefaults,
        ]);
    }

    public function boletosList(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_BOLETOS, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'boletos', true)) {
            return;
        }

        $this->respond(true, [
            ['tipo' => 'Guia Patronal', 'competencia' => '2026-04', 'status' => 'Em aberto'],
            ['tipo' => 'Boleto Sindical', 'competencia' => '2026-03', 'status' => 'Pago'],
        ], 'Boletos e guias carregados.');
    }

    public function calculator(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CALCULATOR);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'calculator')) {
            return;
        }

        $this->render('pages/calculator.php', [
            'title' => 'Calculadora Sindical',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function calculatorData(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CALCULATOR, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'calculator', true)) {
            return;
        }

        $this->respond(true, [
            'aliquota_padrao' => 0.02,
            'multa_padrao' => 0.1,
            'juros_mensal' => 0.01,
        ], 'Parâmetros da calculadora carregados.');
    }

    public function documents(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_DOCUMENTS);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'documents')) {
            return;
        }

        $this->render('pages/documents.php', [
            'title' => 'Documentos',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function documentsList(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_DOCUMENTS, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'documents', true)) {
            return;
        }

        $this->respond(true, [], 'Nenhum documento cadastrado no momento.');
    }

    public function audit(): void
    {
        $user = $this->requireAuditAccess();

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'audit')) {
            return;
        }

        $this->render('pages/audit.php', [
            'title' => 'Auditoria',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function auditList(): void
    {
        $user = $this->requireAuditAccess(true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'audit', true)) {
            return;
        }

        [$where, $params] = $this->auditWhere($this->tenantId($user));
        $limit = min(100, max(10, (int) ($_GET['per_page'] ?? 50)));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $offset = ($page - 1) * $limit;

        $count = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM audit_logs
             LEFT JOIN users ON users.id = audit_logs.user_id
             LEFT JOIN users support_users ON support_users.id = audit_logs.impersonated_by
             ' . $where
        );
        $count->execute($params);

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT audit_logs.id, audit_logs.action AS evento, audit_logs.entity_type,
                    audit_logs.entity_id, audit_logs.old_values, audit_logs.new_values,
                    audit_logs.impersonated_by, audit_logs.created_at AS quando,
                    users.id AS user_id, users.name AS usuario, users.email AS user_email,
                    support_users.name AS suporte_usuario
             FROM audit_logs
             LEFT JOIN users ON users.id = audit_logs.user_id
             LEFT JOIN users support_users ON support_users.id = audit_logs.impersonated_by
             ' . $where . '
             ORDER BY audit_logs.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $this->respond(true, [
            'rows' => array_map([$this, 'normalizeAuditRow'], $statement->fetchAll(PDO::FETCH_ASSOC)),
            'pagination' => [
                'page' => $page,
                'per_page' => $limit,
                'total' => (int) $count->fetchColumn(),
            ],
            'filters' => $this->auditOptions($this->tenantId($user)),
        ], 'Eventos de auditoria carregados.');
    }

    public function auditExport(): void
    {
        $user = $this->requireAuditAccess(true, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'audit', true)) {
            return;
        }

        [$where, $params] = $this->auditWhere($this->tenantId($user));
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT audit_logs.id, audit_logs.action AS evento, audit_logs.entity_type,
                    audit_logs.entity_id, audit_logs.old_values, audit_logs.new_values,
                    audit_logs.impersonated_by, audit_logs.created_at AS quando,
                    users.name AS usuario, users.email AS user_email,
                    support_users.name AS suporte_usuario
             FROM audit_logs
             LEFT JOIN users ON users.id = audit_logs.user_id
             LEFT JOIN users support_users ON support_users.id = audit_logs.impersonated_by
             ' . $where . '
             ORDER BY audit_logs.id DESC
             LIMIT 10000'
        );
        $statement->execute($params);

        $this->auditLog('AUDIT_EXPORT', 'audit_logs', null, [], [
            'filters' => $_GET,
            'limit' => 10000,
        ], $this->tenantId($user));

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="auditoria_sindg.csv"');

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            return;
        }

        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Data/Hora', 'Usuário', 'E-mail', 'Suporte', 'Ação', 'Código técnico', 'Entidade', 'Referência técnica', 'Antes', 'Depois'], ';');

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $normalized = $this->normalizeAuditRow($row);
            fputcsv($out, [
                $normalized['quando'],
                $normalized['usuario'],
                $normalized['user_email_masked'],
                $normalized['suporte_usuario'] ?: ($normalized['impersonated_by'] ? 'Sim' : 'Não'),
                $normalized['action_label'],
                $normalized['evento'],
                $normalized['entity_label'],
                trim((string) ($normalized['entity_type'] ?? '') . ($normalized['entity_id'] ? ' #' . $normalized['entity_id'] : '')),
                json_encode($normalized['old_values'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode($normalized['new_values'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ], ';');
        }

        fclose($out);
    }

    private function requireAuditAccess(bool $json = false, bool $export = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_AUDIT, $json);

        if ($user === null) {
            return null;
        }

        if ($export && !$this->hasPermission(Permissions::TENANT_AUDIT_EXPORT, $user) && !$this->hasPermission(Permissions::TENANT_ADMIN, $user)) {
            $this->forbid($json);
            return null;
        }

        if (!$export && !$this->hasPermission(Permissions::TENANT_AUDIT_VIEW, $user) && !$this->hasPermission(Permissions::TENANT_FEATURE_AUDIT, $user)) {
            $this->forbid($json);
            return null;
        }

        return $user;
    }

    /**
     * @return array{0:string,1:array<string,int|string>}
     */
    private function auditWhere(int $tenantId): array
    {
        $where = ' WHERE audit_logs.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        $action = strtoupper(trim((string) ($_GET['action'] ?? '')));
        if ($action !== '') {
            $where .= ' AND audit_logs.action = :action';
            $params['action'] = $action;
        }

        $entity = trim((string) ($_GET['entity_type'] ?? ''));
        if ($entity !== '') {
            $where .= ' AND audit_logs.entity_type = :entity_type';
            $params['entity_type'] = $entity;
        }

        $userId = (int) ($_GET['user_id'] ?? 0);
        if ($userId > 0) {
            $where .= ' AND audit_logs.user_id = :user_id';
            $params['user_id'] = $userId;
        }

        $from = $this->auditDateQuery('from');
        if ($from !== '') {
            $where .= ' AND audit_logs.created_at >= :from_date';
            $params['from_date'] = $from . ' 00:00:00';
        }

        $to = $this->auditDateQuery('to');
        if ($to !== '') {
            $where .= ' AND audit_logs.created_at <= :to_date';
            $params['to_date'] = $to . ' 23:59:59';
        }

        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND (audit_logs.action LIKE :q OR audit_logs.entity_type LIKE :q OR users.name LIKE :q OR users.email LIKE :q)';
            $params['q'] = '%' . $q . '%';
        }

        return [$where, $params];
    }

    private function auditDateQuery(string $key): string
    {
        $value = trim((string) ($_GET[$key] ?? ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizeAuditRow(array $row): array
    {
        $row['old_values'] = $this->decodeAuditJson($row['old_values'] ?? null);
        $row['new_values'] = $this->decodeAuditJson($row['new_values'] ?? null);
        $row['impersonated_by'] = (int) ($row['impersonated_by'] ?? 0);
        $row['entity_id'] = $row['entity_id'] !== null ? (int) $row['entity_id'] : null;
        $row['entity_label'] = $this->auditEntityLabel((string) ($row['entity_type'] ?? ''));
        $row['action_label'] = $this->auditActionLabel((string) ($row['evento'] ?? ''));
        $row['user_email_masked'] = DataMasker::maskEmail((string) ($row['user_email'] ?? '')) ?: '';
        $row['user_email'] = $row['user_email_masked'];
        $row['user_id'] = isset($row['user_id']) ? (int) $row['user_id'] : null;

        return $row;
    }

    private function auditActionLabel(string $action): string
    {
        return match ($action) {
            'LOGIN' => 'Login realizado',
            'CREATE' => 'Cadastro criado',
            'UPDATE' => 'Cadastro atualizado',
            'DELETE' => 'Registro excluído',
            'STATUS', 'STATUS_CHANGE' => 'Status alterado',
            'BLOCK' => 'Usuário bloqueado',
            'RESET_PASSWORD' => 'Senha redefinida',
            'UPDATE_GENERAL' => 'Dados gerais atualizados',
            'UPDATE_PERMISSIONS' => 'Permissões atualizadas',
            'UPDATE_SETTINGS' => 'Configurações atualizadas',
            'UPLOAD_LOGO' => 'Logo atualizada',
            'GENERATE' => 'Boletos gerados',
            'PAYMENT_MANUAL' => 'Baixa manual registrada',
            'STATUS_CHANGE_BATCH_CANCEL' => 'Cancelamento em lote',
            'SECOND_COPY_PREVIEW' => 'Segunda via visualizada',
            'SECOND_COPY_PRINT' => 'Boleto impresso',
            'BOLETO_BATCH_PRINT' => 'Impressão em lote',
            'BOLETO_BATCH_PRINT_LIST' => 'Lista de impressão em lote',
            'BOLETO_EMAIL_SENT' => 'Boleto enviado por e-mail',
            'BOLETO_EMAIL_BATCH' => 'Lote de e-mails de boletos',
            'API_UPDATE_DUE_DATE' => 'Vencimento alterado no banco',
            'API_CANCEL_BOLETOS' => 'Cancelamento via banco',
            'API_BANKING_CREDENTIALS_SAVE' => 'Credenciais bancárias salvas',
            'API_BANKING_CREDENTIALS_DELETE' => 'Credenciais bancárias removidas',
            'API_BANKING_CERTIFICATE_UPLOAD' => 'Certificado bancário enviado',
            'CNAB_REMITTANCE_GENERATE' => 'Remessa CNAB gerada',
            'CNAB_REMITTANCE_DOWNLOAD' => 'Remessa CNAB baixada',
            'CNAB_REMITTANCE_ITEMS_EXPORT' => 'Itens de remessa exportados',
            'CNAB_RETURN_IMPORT' => 'Retorno CNAB importado',
            'CNAB_RETURN_PAYMENT_APPLIED' => 'Baixa aplicada por retorno CNAB',
            'CNAB_RETURN_DIVERGENCE' => 'Divergência de retorno CNAB',
            'CNAB_RETURN_RECONCILE_IGNORE' => 'Divergência CNAB ignorada',
            'CNAB_RETURN_RECONCILE_APPLY' => 'Divergência CNAB conciliada',
            'CNAB_INSTRUCTION_GENERATE' => 'Instrução bancária gerada',
            'CNAB_INSTRUCTION_DOWNLOAD' => 'Instrução bancária baixada',
            'CNAB_INSTRUCTION_CONFIRMED' => 'Instrução bancária confirmada',
            'CNAB_INSTRUCTION_REJECTED' => 'Instrução bancária rejeitada',
            'BANK_STATEMENT_QUERY' => 'Extrato bancário consultado',
            'BANK_STATEMENT_EXPORT' => 'Extrato bancário exportado',
            'RECONCILIATION_RUN' => 'Conciliação bancária executada',
            'RECONCILIATION_MANUAL_MATCH' => 'Conciliação manual aplicada',
            'RECONCILIATION_RESOLVE' => 'Item de conciliação resolvido',
            'REPORT_EXPORT' => 'Relatório exportado',
            'REPORT_PRINT' => 'Relatório impresso',
            'ARRECADACAO_EXPORT' => 'Arrecadação exportada',
            'MAILING_EXPORT' => 'Mala direta exportada',
            'MAILING_LABELS_PRINT' => 'Etiquetas impressas',
            'MAILING_LABEL_TEMPLATE_CREATE' => 'Modelo de etiqueta criado',
            'MAILING_LABEL_TEMPLATE_UPDATE' => 'Modelo de etiqueta atualizado',
            'MAILING_LABEL_TEMPLATE_DELETE' => 'Modelo de etiqueta removido',
            'MAILING_EMAIL_TEMPLATE_CREATE' => 'Template de e-mail criado',
            'MAILING_EMAIL_TEMPLATE_UPDATE' => 'Template de e-mail atualizado',
            'MAILING_EMAIL_TEMPLATE_DELETE' => 'Template de e-mail removido',
            'MAILING_EMAIL_CAMPAIGN_CREATE' => 'Campanha de e-mail criada',
            'CCT_OLDER_VERSIONS_DEACTIVATED' => 'Versões CCT anteriores inativadas',
            'CSV_IMPORT' => 'Importação CSV aplicada',
            'VALIDATE' => 'Validação executada',
            'VALIDATE_BATCH' => 'Validação em lote executada',
            'OVERRIDE' => 'Decisão manual registrada',
            'SMTP_TEST' => 'Teste SMTP executado',
            'AUDIT_EXPORT' => 'Auditoria exportada',
            'IMPERSONATE_START' => 'Modo suporte iniciado',
            'IMPERSONATE_STOP' => 'Modo suporte encerrado',
            'SUSPEND' => 'Sindicato suspenso',
            'SECURITY_DENIED' => 'Ação bloqueada por segurança',
            default => $action !== '' ? ucfirst(strtolower(str_replace('_', ' ', $action))) : 'Ação registrada',
        };
    }

    private function auditEntityLabel(string $entity): string
    {
        return match ($entity) {
            'companies' => 'Contribuintes',
            'accountants' => 'Escritórios',
            'boletos' => 'Boletos',
            'billing_batches' => 'Lotes de boletos',
            'users' => 'Usuários',
            'tenants' => 'Sindicatos',
            'tenant_profile' => 'Perfil do sindicato',
            'tenant_boleto_settings' => 'Textos do boleto',
            'tenant_smtp_settings' => 'Configuração SMTP',
            'tenant_boleto_email_settings' => 'Destinatários de boletos',
            'tenant_mailing_settings' => 'Destinatários de mala direta',
            'contribution_types' => 'Tipos de contribuição',
            'contribution_rates' => 'Tabelas CCT',
            'cities' => 'Cidades/base',
            'activities' => 'CNAEs',
            'regimes' => 'Regimes',
            'company_sizes' => 'Portes',
            'banks' => 'Bancos',
            'bank_branches' => 'Agências',
            'bank_accounts' => 'Contas bancárias',
            'bank_api_credentials' => 'Credenciais bancárias',
            'bank_statement_queries' => 'Consultas de extrato',
            'bank_reconciliation_runs' => 'Conciliações bancárias',
            'bank_reconciliation_items' => 'Itens de conciliação',
            'cnab_remittance_files' => 'Arquivos CNAB de remessa',
            'cnab_return_files' => 'Arquivos CNAB de retorno',
            'cnab_return_items' => 'Itens de retorno CNAB',
            'cnab_instruction_files' => 'Instruções bancárias',
            'cnab_instruction_items' => 'Itens de instrução bancária',
            'reports' => 'Relatórios',
            'mailing' => 'Mala direta',
            'mailing_label_templates' => 'Modelos de etiqueta',
            'mailing_email_templates' => 'Templates de e-mail',
            'mailing_email_campaigns' => 'Campanhas de e-mail',
            'holidays' => 'Feriados',
            'repis_authorizations' => 'Autorizações REPIS',
            'repis_settings' => 'Configurações REPIS',
            'audit_logs' => 'Auditoria',
            default => $entity !== '' ? ucfirst(str_replace('_', ' ', $entity)) : 'Registro',
        };
    }

    private function decodeAuditJson(mixed $value): array
    {
        if (!is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array{actions:array<int,string>,entities:array<int,string>,users:array<int,array<string,mixed>>}
     */
    private function auditOptions(int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();

        $actions = $pdo->prepare(
            'SELECT DISTINCT action FROM audit_logs WHERE tenant_id = :tenant_id ORDER BY action ASC'
        );
        $actions->execute(['tenant_id' => $tenantId]);

        $entities = $pdo->prepare(
            'SELECT DISTINCT entity_type FROM audit_logs WHERE tenant_id = :tenant_id ORDER BY entity_type ASC'
        );
        $entities->execute(['tenant_id' => $tenantId]);

        $users = $pdo->prepare(
            'SELECT DISTINCT users.id, users.name, users.email
             FROM audit_logs
             INNER JOIN users ON users.id = audit_logs.user_id
             WHERE audit_logs.tenant_id = :tenant_id
             ORDER BY users.name ASC'
        );
        $users->execute(['tenant_id' => $tenantId]);

        $auditUsers = $users->fetchAll(PDO::FETCH_ASSOC);
        foreach ($auditUsers as &$auditUser) {
            $auditUser['email_masked'] = DataMasker::maskEmail((string) ($auditUser['email'] ?? '')) ?: '';
            unset($auditUser['email']);
        }
        unset($auditUser);

        return [
            'actions' => array_values(array_filter(array_map('strval', $actions->fetchAll(PDO::FETCH_COLUMN)))),
            'entities' => array_values(array_filter(array_map('strval', $entities->fetchAll(PDO::FETCH_COLUMN)))),
            'users' => $auditUsers,
        ];
    }

    public function institucional(): void
    {
        $user = $this->requireTenantPanelContext();

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::USERS_VIEW, $user)
        ) {
            $this->forbid();
            return;
        }

        $this->render('pages/institucional/index.php', [
            'title' => 'Institucional',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
            'users_api_base' => '/api/users/',
            'users_scope' => 'tenant',
            'can_manage_all_tenants' => false,
            'can_create_super_admin' => false,
            'can_create_admin_sindicato' => $this->hasPermission(Permissions::USERS_CREATE_ADMIN_SINDICATO, $user),
            'can_update_users' => $this->hasPermission(Permissions::USERS_UPDATE, $user),
            'can_toggle_status' => $this->hasPermission(Permissions::USERS_STATUS_TOGGLE, $user),
            'can_reset_password' => $this->hasPermission(Permissions::USERS_RESET_PASSWORD, $user),
            'can_block_users' => $this->hasPermission(Permissions::USERS_BLOCK, $user),
            'show_license_usage' => true,
            'can_manage_profile' => $this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user),
        ]);
    }

    public function settingsData(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT tenants.id, tenants.name, tenants.nome_fantasia, tenants.cnpj,
                    tenants.codigo_sindical, tenants.subdominio, tenants.status, tenants.features,
                    logo, logo_report, logo_boleto,
                    address, address_number, address_complement, district, city, state, zip_code,
                    inscricao_estadual, phone, fax, site, email, contribution_email,
                    tenant_limits.subscription_expires_at
             FROM tenants
             LEFT JOIN tenant_limits ON tenant_limits.tenant_id = tenants.id
             WHERE tenants.id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $this->tenantId($user)]);
        $tenant = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        if (!empty($tenant['features'])) {
            $tenant['features'] = $this->toArrayValue($tenant['features']);
        }

        $this->respond(true, $tenant, 'Configurações carregadas.');
    }

    public function profileSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];

        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            $this->respond(false, [], 'O nome do sindicato é obrigatório.', 422);
            return;
        }

        $email = trim((string) ($payload['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, [], 'E-mail inválido.', 422);
            return;
        }

        $contributionEmail = trim((string) ($payload['contribution_email'] ?? ''));
        if ($contributionEmail !== '' && !filter_var($contributionEmail, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, [], 'E-mail de contribuições inválido.', 422);
            return;
        }

        $state = strtoupper(trim((string) ($payload['state'] ?? '')));
        if ($state !== '' && strlen($state) !== 2) {
            $this->respond(false, [], 'UF deve ter 2 caracteres.', 422);
            return;
        }

        $logo = $this->safeLogoPath($payload['logo'] ?? '');
        $logoReport = $this->safeLogoPath($payload['logo_report'] ?? '');
        $logoBoleto = $this->safeLogoPath($payload['logo_boleto'] ?? '');
        $tenantId = $this->tenantId($user);
        $pdo = Database::getInstance()->getConnection();
        $before = $this->tenantProfileSnapshot($tenantId);
        $pdo->prepare(
            'UPDATE tenants SET
                name                    = :name,
                nome_fantasia           = :nome_fantasia,
                codigo_sindical         = :codigo_sindical,
                logo                    = :logo,
                logo_report             = :logo_report,
                logo_boleto             = :logo_boleto,
                address                 = :address,
                address_number          = :address_number,
                address_complement      = :address_complement,
                district                = :district,
                city                    = :city,
                state                   = :state,
                zip_code                = :zip_code,
                inscricao_estadual      = :inscricao_estadual,
                phone                   = :phone,
                fax                     = :fax,
                site                    = :site,
                email                   = :email,
                contribution_email      = :contribution_email
             WHERE id = :tenant_id'
        )->execute([
            'name'                    => $name,
            'nome_fantasia'           => $this->nullIfEmpty($payload['nome_fantasia'] ?? ''),
            'codigo_sindical'         => $this->nullIfEmpty($payload['codigo_sindical'] ?? ''),
            'logo'                    => $logo,
            'logo_report'             => $logoReport,
            'logo_boleto'             => $logoBoleto,
            'address'                 => $this->nullIfEmpty($payload['address'] ?? ''),
            'address_number'          => $this->nullIfEmpty($payload['address_number'] ?? ''),
            'address_complement'      => $this->nullIfEmpty($payload['address_complement'] ?? ''),
            'district'                => $this->nullIfEmpty($payload['district'] ?? ''),
            'city'                    => $this->nullIfEmpty($payload['city'] ?? ''),
            'state'                   => $state !== '' ? $state : null,
            'zip_code'                => $this->nullIfEmpty($payload['zip_code'] ?? ''),
            'inscricao_estadual'      => $this->nullIfEmpty($payload['inscricao_estadual'] ?? ''),
            'phone'                   => $this->nullIfEmpty($payload['phone'] ?? ''),
            'fax'                     => $this->nullIfEmpty($payload['fax'] ?? ''),
            'site'                    => $this->nullIfEmpty($payload['site'] ?? ''),
            'email'                   => $email !== '' ? $email : null,
            'contribution_email'      => $contributionEmail !== '' ? $contributionEmail : null,
            'tenant_id'               => $tenantId,
        ]);

        $after = $this->tenantProfileSnapshot($tenantId);
        $this->auditLog('UPDATE', 'tenant_profile', $tenantId, $before, $after, $tenantId);
        Logger::write('Tenant profile updated', 'INFO', [
            'tenant_id' => $tenantId,
            'user_id' => (int) ($user['id'] ?? 0),
        ]);

        $this->respond(true, [], 'Perfil atualizado com sucesso.');
    }

    public function profileLogoUpload(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $slot = (string) ($_POST['slot'] ?? '');
        if (!in_array($slot, ['logo', 'logo_report', 'logo_boleto'], true)) {
            $this->respond(false, [], 'Tipo de logo inválido.', 422);
            return;
        }

        if (empty($_FILES['logo']) || !is_array($_FILES['logo'])) {
            $this->respond(false, [], 'Arquivo de logo não recebido.', 422);
            return;
        }

        $upload = $_FILES['logo'];
        if ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            $this->respond(false, [], 'Não foi possível receber o arquivo de logo.', 422);
            return;
        }

        $size = (int) ($upload['size'] ?? 0);
        if ($size <= 0 || $size > 2 * 1024 * 1024) {
            $this->respond(false, [], 'Logo deve ter no máximo 2 MB.', 422);
            return;
        }

        $tmpPath = (string) $upload['tmp_name'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        $extensions = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
        ];

        if (!isset($extensions[$mime])) {
            $this->respond(false, [], 'Use uma imagem PNG, JPG ou WebP.', 422);
            return;
        }

        if (@getimagesize($tmpPath) === false) {
            $this->respond(false, [], 'Arquivo de imagem inválido.', 422);
            return;
        }

        $tenantId = $this->tenantId($user);
        $directory = dirname(__DIR__, 2) . '/public/uploads/tenant-logos/' . $tenantId;
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            Logger::write('Tenant logo upload directory failed', 'ERROR', [
                'tenant_id' => $tenantId,
                'slot' => $slot,
                'directory' => $directory,
                'parent_writable' => is_writable(dirname($directory)),
            ]);
            $this->respond(false, [], 'Não foi possível preparar o diretório de logos.', 500);
            return;
        }

        $filename = sprintf('%s_%s.%s', $slot, date('YmdHis'), $extensions[$mime]);
        $absolutePath = $directory . '/' . $filename;
        if (!move_uploaded_file($tmpPath, $absolutePath)) {
            Logger::write('Tenant logo upload move failed', 'ERROR', [
                'tenant_id' => $tenantId,
                'slot' => $slot,
                'directory' => $directory,
                'directory_writable' => is_writable($directory),
                'tmp_path' => $tmpPath,
                'tmp_readable' => is_readable($tmpPath),
                'target' => $absolutePath,
            ]);
            $this->respond(false, [], 'Não foi possível salvar a logo.', 500);
            return;
        }

        $relativePath = '/uploads/tenant-logos/' . $tenantId . '/' . $filename;
        $before = $this->tenantProfileSnapshot($tenantId);
        Database::getInstance()->getConnection()->prepare(
            "UPDATE tenants SET {$slot} = :path WHERE id = :tenant_id"
        )->execute([
            'path' => $relativePath,
            'tenant_id' => $tenantId,
        ]);
        $after = $this->tenantProfileSnapshot($tenantId);

        $this->auditLog('UPLOAD_LOGO', 'tenant_profile', $tenantId, $before, $after, $tenantId);
        Logger::write('Tenant logo uploaded', 'INFO', [
            'tenant_id' => $tenantId,
            'slot' => $slot,
            'path' => $relativePath,
        ]);

        $this->respond(true, ['path' => $relativePath, 'slot' => $slot], 'Logo enviada com sucesso.');
    }

    public function boletoTemplateData(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $tenantId = $this->tenantId($user);
        $pdo = Database::getInstance()->getConnection();
        $settingsStatement = $pdo->prepare(
            'SELECT tenant_id, COALESCE(template_key, "legacy_a4") AS template_key, primary_color, header_note, footer_text,
                    show_logo, show_union_code, show_contribution_email
             FROM tenant_boleto_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $settingsStatement->execute(['tenant_id' => $tenantId]);
        $settings = $settingsStatement->fetch(PDO::FETCH_ASSOC) ?: [
            'tenant_id' => $tenantId,
            'template_key' => 'legacy_a4',
            'primary_color' => '#F97316',
            'header_note' => '',
            'footer_text' => '',
            'show_logo' => 1,
            'show_union_code' => 1,
            'show_contribution_email' => 1,
        ];

        $typesStatement = $pdo->prepare(
            'SELECT contribution_types.id, contribution_types.description,
                    contribution_type_boleto_settings.intro_text,
                    contribution_type_boleto_settings.late_payment_text,
                    contribution_type_boleto_settings.after_table_text,
                    COALESCE(
                        contribution_type_boleto_settings.bank_instruction_table_text,
                        "SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO"
                    ) AS bank_instruction_table_text,
                    COALESCE(contribution_type_boleto_settings.show_rates_table, 1) AS show_rates_table
             FROM contribution_types
             LEFT JOIN contribution_type_boleto_settings
                ON contribution_type_boleto_settings.contribution_type_id = contribution_types.id
               AND contribution_type_boleto_settings.tenant_id = contribution_types.tenant_id
             WHERE contribution_types.tenant_id = :tenant_id
               AND contribution_types.status = 1
             ORDER BY contribution_types.description ASC'
        );
        $typesStatement->execute(['tenant_id' => $tenantId]);

        $templatesStatement = $pdo->prepare(
            'SELECT template_key, name, description, is_default
             FROM boleto_print_templates
             WHERE status = 1
             ORDER BY is_default DESC, name ASC'
        );
        $templatesStatement->execute();

        $this->respond(true, [
            'settings' => $settings,
            'templates' => $templatesStatement->fetchAll(PDO::FETCH_ASSOC),
            'contribution_types' => $typesStatement->fetchAll(PDO::FETCH_ASSOC),
        ], 'Configuração de boleto carregada.');
    }

    public function boletoTemplateSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $tenantId = $this->tenantId($user);
        $settings = is_array($payload['settings'] ?? null) ? $payload['settings'] : [];
        $texts = is_array($payload['contribution_texts'] ?? null) ? $payload['contribution_texts'] : [];
        $primaryColor = trim((string) ($settings['primary_color'] ?? '#F97316'));

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $primaryColor)) {
            $this->respond(false, [], 'Cor principal inválida.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $before = $this->boletoTemplateSnapshot($tenantId);
        $pdo->beginTransaction();

        try {
            $pdo->prepare(
                'INSERT INTO tenant_boleto_settings
                    (tenant_id, template_key, primary_color, header_note, footer_text, show_logo, show_union_code, show_contribution_email)
                 VALUES
                    (:tenant_id, :template_key, :primary_color, :header_note, :footer_text, :show_logo, :show_union_code, :show_contribution_email)
                 ON DUPLICATE KEY UPDATE
                    template_key = VALUES(template_key),
                    primary_color = VALUES(primary_color),
                    header_note = VALUES(header_note),
                    footer_text = VALUES(footer_text),
                    show_logo = VALUES(show_logo),
                    show_union_code = VALUES(show_union_code),
                    show_contribution_email = VALUES(show_contribution_email)'
            )->execute([
                'tenant_id' => $tenantId,
                'template_key' => $this->validBoletoTemplateKey((string) ($settings['template_key'] ?? 'legacy_a4')),
                'primary_color' => $primaryColor,
                'header_note' => $this->limitedText($settings['header_note'] ?? '', 12000),
                'footer_text' => $this->limitedText($settings['footer_text'] ?? '', 12000),
                'show_logo' => !empty($settings['show_logo']) ? 1 : 0,
                'show_union_code' => !empty($settings['show_union_code']) ? 1 : 0,
                'show_contribution_email' => !empty($settings['show_contribution_email']) ? 1 : 0,
            ]);

            $typeCheck = $pdo->prepare(
                'SELECT COUNT(*)
                 FROM contribution_types
                 WHERE id = :id AND tenant_id = :tenant_id'
            );
            $upsert = $pdo->prepare(
                'INSERT INTO contribution_type_boleto_settings
                    (tenant_id, contribution_type_id, intro_text, late_payment_text, after_table_text, bank_instruction_table_text, show_rates_table)
                 VALUES
                    (:tenant_id, :contribution_type_id, :intro_text, :late_payment_text, :after_table_text, :bank_instruction_table_text, :show_rates_table)
                 ON DUPLICATE KEY UPDATE
                    intro_text = VALUES(intro_text),
                    late_payment_text = VALUES(late_payment_text),
                    after_table_text = VALUES(after_table_text),
                    bank_instruction_table_text = VALUES(bank_instruction_table_text),
                    show_rates_table = VALUES(show_rates_table)'
            );

            foreach ($texts as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $typeId = (int) ($row['contribution_type_id'] ?? 0);
                if ($typeId <= 0) {
                    continue;
                }

                $typeCheck->execute(['id' => $typeId, 'tenant_id' => $tenantId]);
                if ((int) $typeCheck->fetchColumn() === 0) {
                    continue;
                }

                $upsert->execute([
                    'tenant_id' => $tenantId,
                    'contribution_type_id' => $typeId,
                    'intro_text' => $this->limitedText($row['intro_text'] ?? '', 20000),
                    'late_payment_text' => $this->limitedText($row['late_payment_text'] ?? '', 8000),
                    'after_table_text' => $this->limitedText($row['after_table_text'] ?? '', 20000),
                    'bank_instruction_table_text' => $this->cleanBankInstructionTableText(
                        $row['bank_instruction_table_text'] ?? 'SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO',
                        160
                    ),
                    'show_rates_table' => !empty($row['show_rates_table']) ? 1 : 0,
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            Logger::write('Boleto template save failed', 'ERROR', [
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível salvar os textos do boleto.', 500);
            return;
        }

        $after = $this->boletoTemplateSnapshot($tenantId);
        $this->auditLog('UPDATE', 'tenant_boleto_settings', $tenantId, $before, $after, $tenantId);
        Logger::write('Boleto template settings updated', 'INFO', [
            'tenant_id' => $tenantId,
            'user_id' => (int) ($user['id'] ?? 0),
        ]);

        $this->respond(true, [], 'Textos do boleto salvos com sucesso.');
    }

    public function smtpSettingsData(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $tenantId = $this->tenantId($user);
        $pdo = Database::getInstance()->getConnection();
        $statement = $pdo->prepare(
            'SELECT tenant_smtp_settings.enabled,
                    tenant_smtp_settings.allow_mailing,
                    tenant_smtp_settings.from_name,
                    tenant_smtp_settings.from_email,
                    tenant_smtp_settings.reply_to_email,
                    tenant_smtp_settings.smtp_host,
                    tenant_smtp_settings.smtp_port,
                    tenant_smtp_settings.smtp_username,
                    tenant_smtp_settings.smtp_password_enc,
                    tenant_smtp_settings.encryption,
                    tenant_smtp_settings.auth_required,
                    tenant_smtp_settings.mailing_process_limit,
                    tenant_smtp_settings.boleto_email_batch_limit,
                    tenant_smtp_settings.last_test_status,
                    tenant_smtp_settings.last_test_message,
                    tenant_smtp_settings.last_tested_at,
                    tenants.name AS tenant_name,
                    tenants.email AS tenant_email,
                    tenants.contribution_email
             FROM tenants
             LEFT JOIN tenant_smtp_settings
                ON tenant_smtp_settings.tenant_id = tenants.id
             WHERE tenants.id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        $fromEmail = (string) (($row['from_email'] ?? '') ?: ($row['contribution_email'] ?? '') ?: ($row['tenant_email'] ?? ''));
        $this->respond(true, [
            'enabled' => (int) ($row['enabled'] ?? 0),
            'allow_mailing' => (int) ($row['allow_mailing'] ?? 0),
            'from_name' => (string) (($row['from_name'] ?? '') ?: ($row['tenant_name'] ?? '')),
            'from_email' => $fromEmail,
            'reply_to_email' => (string) (($row['reply_to_email'] ?? '') ?: $fromEmail),
            'smtp_host' => (string) ($row['smtp_host'] ?? ''),
            'smtp_port' => $row['smtp_port'] !== null ? (int) $row['smtp_port'] : 587,
            'smtp_username' => (string) ($row['smtp_username'] ?? ''),
            'password_configured' => trim((string) ($row['smtp_password_enc'] ?? '')) !== '',
            'encryption' => (string) (($row['encryption'] ?? '') ?: 'tls'),
            'auth_required' => (int) ($row['auth_required'] ?? 1),
            'mailing_process_limit' => $this->intClamp($row['mailing_process_limit'] ?? 20, 1, 500),
            'boleto_email_batch_limit' => $this->intClamp($row['boleto_email_batch_limit'] ?? 300, 1, 2000),
            'last_test_status' => (string) (($row['last_test_status'] ?? '') ?: 'not_tested'),
            'last_test_message' => (string) ($row['last_test_message'] ?? ''),
            'last_tested_at' => $row['last_tested_at'] ?? null,
        ], 'Configuração SMTP carregada.');
    }

    public function smtpSettingsSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $tenantId = $this->tenantId($user);
        $enabled = !empty($payload['enabled']) ? 1 : 0;
        $allowMailing = !empty($payload['allow_mailing']) ? 1 : 0;
        $authRequired = !array_key_exists('auth_required', $payload) || !empty($payload['auth_required']) ? 1 : 0;
        $fromName = $this->limitedPlainText($payload['from_name'] ?? '', 150);
        $fromEmail = strtolower(trim((string) ($payload['from_email'] ?? '')));
        $replyToEmail = strtolower(trim((string) ($payload['reply_to_email'] ?? '')));
        $smtpHost = trim((string) ($payload['smtp_host'] ?? ''));
        $smtpPort = (int) ($payload['smtp_port'] ?? 0);
        $smtpUsername = $this->limitedPlainText($payload['smtp_username'] ?? '', 180);
        $smtpPassword = (string) ($payload['smtp_password'] ?? '');
        $clearPassword = !empty($payload['clear_password']);
        $encryption = (string) ($payload['encryption'] ?? 'tls');
        $mailingProcessLimit = $this->intClamp($payload['mailing_process_limit'] ?? 20, 1, 500);
        $boletoEmailBatchLimit = $this->intClamp($payload['boleto_email_batch_limit'] ?? 300, 1, 2000);

        if (!in_array($encryption, ['none', 'ssl', 'tls'], true)) {
            $this->respond(false, [], 'Tipo de criptografia inválido.', 422);
            return;
        }

        if ($fromEmail !== '' && !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, [], 'E-mail remetente inválido.', 422);
            return;
        }

        if ($replyToEmail !== '' && !filter_var($replyToEmail, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, [], 'E-mail de resposta inválido.', 422);
            return;
        }

        if ($smtpHost !== '' && !preg_match('/^[A-Za-z0-9._:-]+$/', $smtpHost)) {
            $this->respond(false, [], 'Servidor SMTP inválido.', 422);
            return;
        }

        if ($smtpPort !== 0 && ($smtpPort < 1 || $smtpPort > 65535)) {
            $this->respond(false, [], 'Porta SMTP inválida.', 422);
            return;
        }

        if ($enabled === 1) {
            if ($fromEmail === '') {
                $this->respond(false, [], 'Informe o e-mail remetente para ativar SMTP.', 422);
                return;
            }

            if ($smtpHost === '') {
                $this->respond(false, [], 'Informe o servidor SMTP para ativar o envio.', 422);
                return;
            }

            if ($smtpPort === 0) {
                $this->respond(false, [], 'Informe a porta SMTP para ativar o envio.', 422);
                return;
            }

            if ($authRequired === 1 && $smtpUsername === null) {
                $this->respond(false, [], 'Informe o usuário SMTP ou desative autenticação.', 422);
                return;
            }
        }

        $pdo = Database::getInstance()->getConnection();
        $before = $this->smtpSettingsSnapshot($tenantId);
        $currentPasswordEnc = (string) ($before['smtp_password_enc'] ?? '');
        $passwordEnc = $clearPassword || $authRequired === 0 ? null : ($currentPasswordEnc !== '' ? $currentPasswordEnc : null);

        if ($smtpPassword !== '') {
            if (strlen($smtpPassword) > 255) {
                $this->respond(false, [], 'Senha SMTP muito longa.', 422);
                return;
            }

            try {
                $passwordEnc = (new CredentialService())->encrypt($smtpPassword);
            } catch (\Throwable $exception) {
                Logger::write('Tenant SMTP password encryption failed', 'ERROR', [
                    'tenant_id' => $tenantId,
                    'error' => $exception->getMessage(),
                ]);
                $this->respond(false, [], 'Não foi possível proteger a senha SMTP.', 500);
                return;
            }
        }

        if ($enabled === 1 && $authRequired === 1 && $passwordEnc === null) {
            $this->respond(false, [], 'Informe a senha SMTP para ativar envio autenticado.', 422);
            return;
        }

        $pdo->prepare(
            'INSERT INTO tenant_smtp_settings
                (tenant_id, enabled, allow_mailing, from_name, from_email, reply_to_email,
                 smtp_host, smtp_port, smtp_username, smtp_password_enc, encryption,
                 auth_required, mailing_process_limit, boleto_email_batch_limit, updated_by)
             VALUES
                (:tenant_id, :enabled, :allow_mailing, :from_name, :from_email, :reply_to_email,
                 :smtp_host, :smtp_port, :smtp_username, :smtp_password_enc, :encryption,
                 :auth_required, :mailing_process_limit, :boleto_email_batch_limit, :updated_by)
             ON DUPLICATE KEY UPDATE
                enabled = VALUES(enabled),
                allow_mailing = VALUES(allow_mailing),
                from_name = VALUES(from_name),
                from_email = VALUES(from_email),
                reply_to_email = VALUES(reply_to_email),
                smtp_host = VALUES(smtp_host),
                smtp_port = VALUES(smtp_port),
                smtp_username = VALUES(smtp_username),
                smtp_password_enc = VALUES(smtp_password_enc),
                encryption = VALUES(encryption),
                auth_required = VALUES(auth_required),
                mailing_process_limit = VALUES(mailing_process_limit),
                boleto_email_batch_limit = VALUES(boleto_email_batch_limit),
                updated_by = VALUES(updated_by),
                last_test_status = IF(smtp_host <> VALUES(smtp_host) OR smtp_port <> VALUES(smtp_port) OR smtp_username <> VALUES(smtp_username), "not_tested", last_test_status),
                last_test_message = IF(smtp_host <> VALUES(smtp_host) OR smtp_port <> VALUES(smtp_port) OR smtp_username <> VALUES(smtp_username), NULL, last_test_message),
                last_tested_at = IF(smtp_host <> VALUES(smtp_host) OR smtp_port <> VALUES(smtp_port) OR smtp_username <> VALUES(smtp_username), NULL, last_tested_at)'
        )->execute([
            'tenant_id' => $tenantId,
            'enabled' => $enabled,
            'allow_mailing' => $allowMailing,
            'from_name' => $fromName,
            'from_email' => $fromEmail !== '' ? $fromEmail : null,
            'reply_to_email' => $replyToEmail !== '' ? $replyToEmail : null,
            'smtp_host' => $smtpHost !== '' ? $smtpHost : null,
            'smtp_port' => $smtpPort > 0 ? $smtpPort : null,
            'smtp_username' => $smtpUsername,
            'smtp_password_enc' => $passwordEnc,
            'encryption' => $encryption,
            'auth_required' => $authRequired,
            'mailing_process_limit' => $mailingProcessLimit,
            'boleto_email_batch_limit' => $boletoEmailBatchLimit,
            'updated_by' => (int) ($user['id'] ?? 0),
        ]);

        $after = $this->smtpSettingsSnapshot($tenantId);
        $this->auditLog('UPDATE', 'tenant_smtp_settings', $tenantId, $this->safeSmtpAuditSnapshot($before), $this->safeSmtpAuditSnapshot($after), $tenantId);
        Logger::write('Tenant SMTP settings updated', 'INFO', [
            'tenant_id' => $tenantId,
            'user_id' => (int) ($user['id'] ?? 0),
            'enabled' => $enabled,
            'allow_mailing' => $allowMailing,
            'mailing_process_limit' => $mailingProcessLimit,
            'boleto_email_batch_limit' => $boletoEmailBatchLimit,
        ]);

        $this->respond(true, [
            'password_configured' => trim((string) ($after['smtp_password_enc'] ?? '')) !== '',
        ], 'Configuração SMTP salva com sucesso.');
    }

    public function boletoEmailSettingsData(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $tenantId = $this->tenantId($user);
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT default_subject, intro_text, button_label, signature_text, email_recipient,
                    company_email_policy, accountant_email_policy, include_company_copy
             FROM tenant_boleto_email_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        $settings = $row !== false ? $row : [
            'default_subject' => 'Boleto de Contribuição — Vcto {vencimento}',
            'intro_text'      => null,
            'button_label'    => 'Visualizar / Imprimir Boleto',
            'signature_text'  => null,
            'email_recipient' => 'company',
            'company_email_policy' => 'email_1',
            'accountant_email_policy' => 'primary',
            'include_company_copy' => 0,
        ];

        $variables = [
            '{contribuinte}', '{protocolo}', '{vencimento}', '{valor}',
            '{exercicio}', '{cnpj}', '{tipo_contribuicao}', '{sindicato}', '{link_segunda_via}',
        ];

        $this->respond(true, ['settings' => $settings, 'variables' => $variables], '');
    }

    public function boletoEmailSettingsSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $payload  = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $tenantId = $this->tenantId($user);

        $defaultSubject  = $this->limitedPlainText($payload['default_subject'] ?? 'Boleto de Contribuição — Vcto {vencimento}', 255);
        $introText       = $this->limitedText($payload['intro_text'] ?? '', 4000);
        $buttonLabel     = $this->limitedPlainText($payload['button_label'] ?? 'Visualizar / Imprimir Boleto', 100);
        $signatureText   = $this->limitedText($payload['signature_text'] ?? '', 4000);
        $emailRecipient  = in_array($payload['email_recipient'] ?? '', ['company', 'accountant'], true)
            ? $payload['email_recipient']
            : 'company';
        $companyEmailPolicy = in_array($payload['company_email_policy'] ?? '', ['email_1', 'email_2', 'email_3', 'all'], true)
            ? $payload['company_email_policy']
            : 'email_1';
        $accountantEmailPolicy = in_array($payload['accountant_email_policy'] ?? '', ['primary', 'general', 'all'], true)
            ? $payload['accountant_email_policy']
            : 'primary';
        $includeCompanyCopy = !empty($payload['include_company_copy']) ? 1 : 0;

        if ($defaultSubject === null || trim($defaultSubject) === '') {
            $this->respond(false, [], 'Assunto padrão é obrigatório.', 422);
            return;
        }

        if ($buttonLabel === null || trim($buttonLabel) === '') {
            $this->respond(false, [], 'Label do botão é obrigatório.', 422);
            return;
        }

        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_boleto_email_settings
                (tenant_id, default_subject, intro_text, button_label, signature_text, email_recipient,
                 company_email_policy, accountant_email_policy, include_company_copy, updated_by)
             VALUES
                (:tenant_id, :default_subject, :intro_text, :button_label, :signature_text, :email_recipient,
                 :company_email_policy, :accountant_email_policy, :include_company_copy, :updated_by)
             ON DUPLICATE KEY UPDATE
                default_subject = VALUES(default_subject),
                intro_text = VALUES(intro_text),
                button_label = VALUES(button_label),
                signature_text = VALUES(signature_text),
                email_recipient = VALUES(email_recipient),
                company_email_policy = VALUES(company_email_policy),
                accountant_email_policy = VALUES(accountant_email_policy),
                include_company_copy = VALUES(include_company_copy),
                updated_by = VALUES(updated_by)'
        )->execute([
            'tenant_id'       => $tenantId,
            'default_subject' => trim($defaultSubject),
            'intro_text'      => $introText !== '' ? $introText : null,
            'button_label'    => trim($buttonLabel),
            'signature_text'  => $signatureText !== '' ? $signatureText : null,
            'email_recipient' => $emailRecipient,
            'company_email_policy' => $companyEmailPolicy,
            'accountant_email_policy' => $accountantEmailPolicy,
            'include_company_copy' => $includeCompanyCopy,
            'updated_by'      => (int) ($user['id'] ?? 0),
        ]);

        $this->auditLog('UPDATE', 'tenant_boleto_email_settings', null, [], [
            'default_subject' => trim($defaultSubject),
            'button_label'    => trim($buttonLabel),
            'email_recipient' => $emailRecipient,
            'company_email_policy' => $companyEmailPolicy,
            'accountant_email_policy' => $accountantEmailPolicy,
            'include_company_copy' => $includeCompanyCopy,
        ], $tenantId);

        $this->respond(true, [], 'Template de e-mail de boleto salvo com sucesso.');
    }

    public function mailingSettingsData(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $tenantId  = $this->tenantId($user);
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT email_recipient, company_email_policy, accountant_email_policy, include_company_copy
             FROM tenant_mailing_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        $settings = $row !== false ? $row : [
            'email_recipient' => 'company',
            'company_email_policy' => 'email_1',
            'accountant_email_policy' => 'primary',
            'include_company_copy' => 0,
        ];

        $this->respond(true, ['settings' => $settings], '');
    }

    public function mailingSettingsSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $payload        = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $tenantId       = $this->tenantId($user);
        $emailRecipient = in_array($payload['email_recipient'] ?? '', ['company', 'accountant'], true)
            ? $payload['email_recipient']
            : 'company';
        $companyEmailPolicy = in_array($payload['company_email_policy'] ?? '', ['email_1', 'email_2', 'email_3', 'all'], true)
            ? $payload['company_email_policy']
            : 'email_1';
        $accountantEmailPolicy = in_array($payload['accountant_email_policy'] ?? '', ['primary', 'general', 'all'], true)
            ? $payload['accountant_email_policy']
            : 'primary';
        $includeCompanyCopy = !empty($payload['include_company_copy']) ? 1 : 0;

        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_mailing_settings
                (tenant_id, email_recipient, company_email_policy, accountant_email_policy, include_company_copy, updated_by)
             VALUES
                (:tenant_id, :email_recipient, :company_email_policy, :accountant_email_policy, :include_company_copy, :updated_by)
             ON DUPLICATE KEY UPDATE
                email_recipient = VALUES(email_recipient),
                company_email_policy = VALUES(company_email_policy),
                accountant_email_policy = VALUES(accountant_email_policy),
                include_company_copy = VALUES(include_company_copy),
                updated_by = VALUES(updated_by)'
        )->execute([
            'tenant_id'      => $tenantId,
            'email_recipient' => $emailRecipient,
            'company_email_policy' => $companyEmailPolicy,
            'accountant_email_policy' => $accountantEmailPolicy,
            'include_company_copy' => $includeCompanyCopy,
            'updated_by'     => (int) ($user['id'] ?? 0),
        ]);

        $this->auditLog('UPDATE', 'tenant_mailing_settings', null, [], [
            'email_recipient' => $emailRecipient,
            'company_email_policy' => $companyEmailPolicy,
            'accountant_email_policy' => $accountantEmailPolicy,
            'include_company_copy' => $includeCompanyCopy,
        ], $tenantId);

        $this->respond(true, [], 'Preferência de destinatário da Mala Direta salva com sucesso.');
    }

    public function smtpSettingsTest(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $settings = $this->smtpSettingsSnapshot($tenantId);
        if ($settings === []) {
            $this->respond(false, [], 'Configure e salve o SMTP antes de testar.', 422);
            return;
        }

        try {
            $message = (new SmtpMailerService(array_merge($settings, ['enabled' => 1])))->testConnection();
            Database::getInstance()->getConnection()->prepare(
                'UPDATE tenant_smtp_settings
                 SET last_test_status = "success", last_test_message = :message, last_tested_at = NOW(), updated_by = :user_id
                 WHERE tenant_id = :tenant_id'
            )->execute([
                'message' => $message,
                'user_id' => (int) ($user['id'] ?? 0),
                'tenant_id' => $tenantId,
            ]);
            $this->auditLog('SMTP_TEST', 'tenant_smtp_settings', $tenantId, [], ['status' => 'success'], $tenantId);
            $notEnabledWarning = (int) ($settings['enabled'] ?? 0) !== 1
                ? ' (atenção: SMTP não está liberado — marque "Liberar esta conta para enviar e-mail" e salve para usar envio)'
                : '';
            $this->respond(true, ['last_test_status' => 'success', 'last_test_message' => $message], $message . $notEnabledWarning);
        } catch (\Throwable $exception) {
            $technicalMessage = mb_substr($exception->getMessage(), 0, 240);
            $message = mb_substr(SmtpMailerService::friendlyError($exception), 0, 240);
            Database::getInstance()->getConnection()->prepare(
                'UPDATE tenant_smtp_settings
                 SET last_test_status = "error", last_test_message = :message, last_tested_at = NOW(), updated_by = :user_id
                 WHERE tenant_id = :tenant_id'
            )->execute([
                'message' => $message,
                'user_id' => (int) ($user['id'] ?? 0),
                'tenant_id' => $tenantId,
            ]);
            Logger::write('Tenant SMTP test failed', 'WARN', [
                'tenant_id' => $tenantId,
                'error' => $technicalMessage,
                'friendly_error' => $message,
            ]);
            $this->respond(false, ['last_test_status' => 'error', 'last_test_message' => $message], 'Falha no teste SMTP: ' . $message, 422);
        }
    }

    private function safeLogoPath(mixed $value): ?string
    {
        $path = trim((string) $value);
        if ($path === '') {
            return null;
        }

        if (str_contains($path, '..')) {
            return null;
        }

        if (preg_match('#^/(uploads|assets)/[A-Za-z0-9_./-]+$#', $path) === 1) {
            return $path;
        }

        return null;
    }

    private function tenantProfileSnapshot(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT name, nome_fantasia, cnpj, codigo_sindical, subdominio,
                    logo, logo_report, logo_boleto, address, address_number,
                    address_complement, district, city, state, zip_code,
                    inscricao_estadual, phone, fax, site, email,
                    contribution_email
             FROM tenants
             WHERE id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function boletoTemplateSnapshot(int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $settings = $pdo->prepare(
            'SELECT *
             FROM tenant_boleto_settings
             WHERE tenant_id = :tenant_id'
        );
        $settings->execute(['tenant_id' => $tenantId]);

        $texts = $pdo->prepare(
            'SELECT contribution_type_id, intro_text, late_payment_text, after_table_text,
                    bank_instruction_table_text, show_rates_table
             FROM contribution_type_boleto_settings
             WHERE tenant_id = :tenant_id
             ORDER BY contribution_type_id ASC'
        );
        $texts->execute(['tenant_id' => $tenantId]);

        return [
            'settings' => $settings->fetch(PDO::FETCH_ASSOC) ?: [],
            'contribution_texts' => $texts->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    private function smtpSettingsSnapshot(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM tenant_smtp_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function safeSmtpAuditSnapshot(array $snapshot): array
    {
        if (isset($snapshot['smtp_password_enc'])) {
            $snapshot['smtp_password_enc'] = trim((string) $snapshot['smtp_password_enc']) !== '' ? '[configured]' : null;
        }

        return $snapshot;
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $str = trim((string) $value);
        return $str !== '' ? $str : null;
    }

    private function limitedText(mixed $value, int $limit): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, $limit);
    }

    private function cleanBankInstructionTableText(mixed $value, int $limit): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        $lines = preg_split('/\R/u', $text) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines), static function (string $line): bool {
            return $line !== '' && preg_match('/^Escrit[oó]rio\s*:/iu', $line) !== 1;
        }));
        $text = trim(implode(' ', $lines));

        return $text !== '' ? mb_substr($text, 0, $limit) : null;
    }

    private function validBoletoTemplateKey(string $templateKey): string
    {
        $templateKey = preg_replace('/[^a-z0-9_\-]/i', '', $templateKey) ?: 'legacy_a4';
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT template_key
             FROM boleto_print_templates
             WHERE template_key = :template_key AND status = 1
             LIMIT 1'
        );
        $statement->execute(['template_key' => $templateKey]);

        return (string) ($statement->fetchColumn() ?: 'legacy_a4');
    }

    private function limitedPlainText(mixed $value, int $limit): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? $text;
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        return $text !== '' ? mb_substr($text, 0, $limit) : null;
    }

    private function intClamp(mixed $value, int $min, int $max): int
    {
        $number = (int) $value;

        return max($min, min($max, $number));
    }

    private function ensureTenantFeatureEnabled(array $user, string $feature, bool $json = false): bool
    {
        $features = $this->toArrayValue($user['features'] ?? []);

        if (in_array($feature, $features, true)) {
            return true;
        }

        $this->forbid($json, 'Módulo indisponível para este tenant.');
        return false;
    }
}
