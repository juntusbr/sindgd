<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Security\DataMasker;
use PDO;

final class TenantAuditRepository
{
    /** @param array<string, mixed> $query @return array{rows:list<array<string,mixed>>,pagination:array<string,int>,filters:array<string,mixed>} */
    public function paginated(int $tenantId, array $query): array
    {
        [$where, $params] = $this->where($tenantId, $query);
        $limit = min(100, max(10, (int) ($query['per_page'] ?? 50)));
        $page = max(1, (int) ($query['page'] ?? 1));
        $offset = ($page - 1) * $limit;
        $pdo = Database::getInstance()->getConnection();

        $count = $pdo->prepare(
            'SELECT COUNT(*)
             FROM audit_logs
             LEFT JOIN users ON users.id = audit_logs.user_id
             LEFT JOIN users support_users ON support_users.id = audit_logs.impersonated_by
             ' . $where
        );
        $count->execute($params);

        $statement = $pdo->prepare(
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

        return [
            'rows' => array_map([$this, 'normalizeRow'], $statement->fetchAll(PDO::FETCH_ASSOC)),
            'pagination' => [
                'page' => $page,
                'per_page' => $limit,
                'total' => (int) $count->fetchColumn(),
            ],
            'filters' => $this->options($tenantId),
        ];
    }

    /** @param array<string, mixed> $query @return list<array<string,mixed>> */
    public function exportRows(int $tenantId, array $query, int $limit = 10000): array
    {
        [$where, $params] = $this->where($tenantId, $query);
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
             LIMIT ' . max(1, $limit)
        );
        $statement->execute($params);

        return array_map([$this, 'normalizeRow'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array<string, mixed> $query @return array{0:string,1:array<string,int|string>} */
    private function where(int $tenantId, array $query): array
    {
        $where = ' WHERE audit_logs.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        $action = trim((string) ($query['action'] ?? ''));
        if ($action !== '') {
            $where .= ' AND audit_logs.action = :action';
            $params['action'] = $action;
        }

        $entity = trim((string) ($query['entity_type'] ?? ''));
        if ($entity !== '') {
            $where .= ' AND audit_logs.entity_type = :entity_type';
            $params['entity_type'] = $entity;
        }

        $userId = (int) ($query['user_id'] ?? 0);
        if ($userId > 0) {
            $where .= ' AND audit_logs.user_id = :user_id';
            $params['user_id'] = $userId;
        }

        $from = $this->dateQuery($query, 'from');
        if ($from !== '') {
            $where .= ' AND audit_logs.created_at >= :from_date';
            $params['from_date'] = $from . ' 00:00:00';
        }

        $to = $this->dateQuery($query, 'to');
        if ($to !== '') {
            $where .= ' AND audit_logs.created_at <= :to_date';
            $params['to_date'] = $to . ' 23:59:59';
        }

        $q = trim((string) ($query['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND (audit_logs.action LIKE :q_action OR audit_logs.entity_type LIKE :q_entity OR users.name LIKE :q_user_name OR users.email LIKE :q_user_email)';
            $params['q_action'] = '%' . $q . '%';
            $params['q_entity'] = '%' . $q . '%';
            $params['q_user_name'] = '%' . $q . '%';
            $params['q_user_email'] = '%' . $q . '%';
        }

        return [$where, $params];
    }

    /** @param array<string, mixed> $query */
    private function dateQuery(array $query, string $key): string
    {
        $value = trim((string) ($query[$key] ?? ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function normalizeRow(array $row): array
    {
        $row['old_values'] = $this->decodeJson($row['old_values'] ?? null);
        $row['new_values'] = $this->decodeJson($row['new_values'] ?? null);
        $row['impersonated_by'] = (int) ($row['impersonated_by'] ?? 0);
        $row['entity_id'] = $row['entity_id'] !== null ? (int) $row['entity_id'] : null;
        $row['entity_label'] = $this->entityLabel((string) ($row['entity_type'] ?? ''));
        $row['action_label'] = $this->actionLabel((string) ($row['evento'] ?? ''));
        $row['user_email_masked'] = DataMasker::maskEmail((string) ($row['user_email'] ?? '')) ?: '';
        $row['user_email'] = $row['user_email_masked'];
        $row['user_id'] = isset($row['user_id']) ? (int) $row['user_id'] : null;

        return $row;
    }

    private function actionLabel(string $action): string
    {
        return match ($action) {
            'LOGIN' => 'Login realizado',
            'CREATE' => 'Cadastro criado',
            'create' => 'Certificado criado',
            'UPDATE' => 'Cadastro atualizado',
            'DELETE' => 'Registro excluído',
            'ARCHIVE', 'SOFT_DELETE' => 'Registro arquivado',
            'INACTIVATE' => 'Registro inativado',
            'STATUS', 'STATUS_CHANGE' => 'Status alterado',
            'BLOCK' => 'Usuário bloqueado',
            'RESET_PASSWORD' => 'Senha redefinida',
            'PASSWORD_RESET_REQUESTED' => 'Redefinição de senha solicitada',
            'PASSWORD_RESET_DONE' => 'Senha redefinida',
            'OWN_PASSWORD_CHANGED' => 'Própria senha alterada',
            'OWN_PROFILE_UPDATED' => 'Próprio perfil atualizado',
            'UPDATE_GENERAL' => 'Dados gerais atualizados',
            'UPDATE_PERMISSIONS' => 'Permissões atualizadas',
            'UPDATE_SETTINGS' => 'Configurações atualizadas',
            'UPLOAD_LOGO' => 'Logo atualizada',
            'UPLOAD_PARTNER_CERTIFICATE' => 'Certificado de parceiro enviado',
            'GENERATE' => 'Boletos gerados',
            'PAYMENT_MANUAL' => 'Baixa manual registrada',
            'BOLETO_PAYMENT_VOIDED' => 'Baixa desconsiderada',
            'BOLETO_PAYMENT_VOID_RESTORED' => 'Baixa restaurada',
            'STATUS_CHANGE_BATCH_CANCEL' => 'Cancelamento em lote',
            'GUIAS_SITCS_FILTER_HARD_DELETED' => 'Guias SITCS apagadas do filtro',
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
            'API_CANCEL_AFTER_MANUAL_PAYMENT' => 'Cancelamento após baixa manual',
            'API_CANCEL_BOLETO' => 'Boleto cancelado no banco',
            'CNAB_REMITTANCE_GENERATE' => 'Remessa CNAB gerada',
            'CNAB_REMITTANCE_DOWNLOAD' => 'Remessa CNAB baixada',
            'CNAB_REMITTANCE_ITEMS_EXPORT' => 'Itens de remessa exportados',
            'CNAB_RETURN_IMPORT' => 'Retorno CNAB importado',
            'CAIXA_SITCS_LOG_IMPORT' => 'Confirmação SITCS importada',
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
            'CSV_EXPORT' => 'CSV exportado',
            'VALIDATE' => 'Validação executada',
            'VALIDATE_BATCH' => 'Validação em lote executada',
            'OVERRIDE' => 'Decisão manual registrada',
            'revoke' => 'Certificado revogado',
            'rotate' => 'Certificado rotacionado',
            'SYNC_CONSULTA' => 'Sincronização consultada',
            'SYNC_ERRO' => 'Falha ao consultar sincronização',
            'SMTP_TEST' => 'Teste SMTP executado',
            'AUDIT_EXPORT' => 'Auditoria exportada',
            'IMPERSONATE_START' => 'Modo suporte iniciado',
            'IMPERSONATE_STOP' => 'Modo suporte encerrado',
            'SUSPEND' => 'Sindicato suspenso',
            'SECURITY_DENIED' => 'Ação bloqueada por segurança',
            default => $action !== '' ? ucfirst(strtolower(str_replace('_', ' ', $action))) : 'Ação registrada',
        };
    }

    private function entityLabel(string $entity): string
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
            'repis_eligibility' => 'Elegibilidade REPIS',
            'integration_api_logs' => 'Integração (outros)',
            default => $entity !== '' ? ucfirst(str_replace('_', ' ', $entity)) : 'Registro',
        };
    }

    private function decodeJson(mixed $value): array
    {
        if (!is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return array{actions:list<string>,entities:list<string>,users:list<array<string,mixed>>} */
    private function options(int $tenantId): array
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
}
