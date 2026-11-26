<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Logger;
use App\Security\Permissions;
use App\Security\Roles;

require_once dirname(__DIR__, 3) . '/app/Core/Database.php';
require_once dirname(__DIR__, 3) . '/app/Core/Logger.php';
require_once dirname(__DIR__, 3) . '/app/Security/Roles.php';
require_once dirname(__DIR__, 3) . '/app/Security/Permissions.php';

final class DatabaseSeeder
{
    /**
     * Subdomínio do tenant de bootstrap de dev. Usado tanto para semear quanto
     * para detectar, em execuções futuras, se esse tenant já foi provisionado
     * por outro caminho (ex: TenantProvisioningService) e virou um cliente
     * real — nesse caso o bootstrap de tenant/users/accountants é pulado por
     * completo para nunca sobrescrever ou anexar contas de demonstração a
     * dados reais.
     */
    private const SEED_TENANT_SUBDOMINIO = 'sincomercio-araraquara';

    public function run(): void
    {
        $seedPasswords = $this->validatedSeedPasswords();
        $pdo = Database::getInstance()->getConnection();
        $tenantAlreadyProvisioned = $this->tenantAlreadyProvisioned($pdo);

        Logger::write('Seeder execution started', 'INFO', [
            'reset_passwords' => filter_var((string) getenv('SINDG_SEED_RESET_PASSWORDS'), FILTER_VALIDATE_BOOLEAN),
            'tenant_bootstrap_skipped' => $tenantAlreadyProvisioned,
        ]);
        $pdo->beginTransaction();

        try {
            if ($tenantAlreadyProvisioned) {
                Logger::write('Seeder de bootstrap ignorado: tenant já provisionado', 'INFO', [
                    'subdominio' => self::SEED_TENANT_SUBDOMINIO,
                ]);
            } else {
                $tenantId = $this->seedTenant($pdo);
                $accountantIds = $this->seedAccountants($pdo, $tenantId);
                $this->seedUsers($pdo, $tenantId, $seedPasswords);
                $this->seedCompanies($pdo, $tenantId, $accountantIds);
                $this->seedTenantLimits($pdo, $tenantId);
            }

            $this->seedPermissions($pdo);
            $this->seedRolePermissions($pdo);

            $pdo->commit();
            Logger::write('Seeder execution completed', 'INFO');
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Logger::write('Seeder execution failed', 'ERROR', [
                'error' => $exception->getMessage(),
            ]);
            throw $exception;
        }
    }

    /**
     * Falha fechada por padrão: só devolve false (permitindo popular) quando
     * o tenant de bootstrap comprovadamente ainda não existe. Qualquer linha
     * já presente — seja o placeholder de dev antigo ou um tenant real que
     * reaproveitou o mesmo subdomínio — bloqueia o bootstrap de dados de
     * tenant nesta execução.
     */
    private function tenantAlreadyProvisioned(PDO $pdo): bool
    {
        $query = $pdo->prepare('SELECT id FROM tenants WHERE subdominio = :subdominio LIMIT 1');
        $query->execute(['subdominio' => self::SEED_TENANT_SUBDOMINIO]);

        return $query->fetchColumn() !== false;
    }

    /**
     * Só é chamado quando tenantAlreadyProvisioned() já confirmou que a linha
     * não existe — por isso um INSERT puro, sem ON DUPLICATE KEY UPDATE.
     */
    private function seedTenant(PDO $pdo): int
    {
        $statement = $pdo->prepare(
            'INSERT INTO tenants (uuid, name, cnpj, logo, subdominio, status, features)
             VALUES (:uuid, :name, :cnpj, :logo, :subdominio, :status, :features)'
        );
        $statement->execute([
            'uuid' => '7d4e8d65-8f35-4d6e-a0b8-2d2f6e8db001',
            'name' => 'Sincomercio Araraquara',
            'cnpj' => '12.345.678/0001-90',
            'logo' => null,
            'subdominio' => self::SEED_TENANT_SUBDOMINIO,
            'status' => 1,
            'features' => json_encode(['empresas', 'escritorios', 'master_data', 'regions', 'cnaes', 'contribution_types', 'mailing', 'arrecadacao', 'boletos', 'cct', 'repis', 'relatorios'], JSON_UNESCAPED_UNICODE),
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * @param array{super_admin: string, admin_sindicato: string, operador_sindicato: string} $passwords
     */
    private function seedUsers(PDO $pdo, int $tenantId, array $passwords): void
    {
        $resetPasswords = filter_var((string) getenv('SINDG_SEED_RESET_PASSWORDS'), FILTER_VALIDATE_BOOLEAN);
        $users = [
            [
                'name' => 'Codex Super Admin',
                'email' => 'superadmin@sincomercio.test',
                'password' => $passwords['super_admin'],
                'role' => Roles::SUPER_ADMIN,
                'tenant_id' => null,
            ],
            [
                'name' => 'Admin Sincomercio Araraquara',
                'email' => 'admin@sincomercioararaquara.test',
                'password' => $passwords['admin_sindicato'],
                'role' => Roles::ADMIN_SINDICATO,
                'tenant_id' => $tenantId,
            ],
            [
                'name' => 'Operador Sincomercio Araraquara',
                'email' => 'operador@sincomercioararaquara.test',
                'password' => $passwords['operador_sindicato'],
                'role' => Roles::OPERADOR_SINDICATO,
                'tenant_id' => $tenantId,
            ],
        ];

        $statement = $pdo->prepare(
            'INSERT INTO users (tenant_id, name, email, password, role, status)
             VALUES (:tenant_id, :name, :email, :password, :role, 1)
             ON DUPLICATE KEY UPDATE
                tenant_id = VALUES(tenant_id),
                name = VALUES(name),
                role = VALUES(role),
                status = VALUES(status)'
        );
        $passwordResetStatement = $pdo->prepare(
            'UPDATE users SET password = :password WHERE email = :email'
        );

        foreach ($users as $user) {
            $passwordHash = password_hash($user['password'], PASSWORD_DEFAULT);
            $statement->execute([
                'tenant_id' => $user['tenant_id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'password' => $passwordHash,
                'role' => $user['role'],
            ]);

            if ($resetPasswords) {
                $passwordResetStatement->execute([
                    'email' => $user['email'],
                    'password' => $passwordHash,
                ]);
            }
        }
    }

    /**
     * Demo identities may only be provisioned in an explicitly opted-in local
     * development environment. Missing or ambiguous environment configuration
     * fails closed before a database connection is opened.
     *
     * @return array{super_admin: string, admin_sindicato: string, operador_sindicato: string}
     */
    private function validatedSeedPasswords(): array
    {
        $environment = strtolower(trim((string) getenv('APP_ENV')));
        $allowDemoSeeding = filter_var(
            (string) getenv('SINDG_ALLOW_DEMO_SEEDING'),
            FILTER_VALIDATE_BOOLEAN
        );

        if ($environment !== 'development' || !$allowDemoSeeding) {
            throw new RuntimeException(
                'Seeder de demonstração bloqueado: exige APP_ENV=development e SINDG_ALLOW_DEMO_SEEDING=true.'
            );
        }

        $passwords = [
            'super_admin' => $this->seedPassword('SINDG_SEED_SUPER_ADMIN_PASSWORD'),
            'admin_sindicato' => $this->seedPassword('SINDG_SEED_TENANT_ADMIN_PASSWORD'),
            'operador_sindicato' => $this->seedPassword('SINDG_SEED_TENANT_OPERATOR_PASSWORD'),
        ];

        if (count(array_unique($passwords)) !== count($passwords)) {
            throw new RuntimeException('Cada identidade de demonstração deve usar uma senha distinta.');
        }

        return $passwords;
    }

    private function seedPassword(string $environmentKey): string
    {
        $password = (string) getenv($environmentKey);
        $length = strlen($password);

        if (
            $length < 16
            || $length > 72
            || !preg_match('/[a-z]/', $password)
            || !preg_match('/[A-Z]/', $password)
            || !preg_match('/[0-9]/', $password)
            || !preg_match('/[^a-zA-Z0-9]/', $password)
        ) {
            throw new RuntimeException(
                "{$environmentKey} deve ter de 16 a 72 bytes e incluir maiúscula, minúscula, número e símbolo."
            );
        }

        $forbiddenDefaults = [
            'Super' . '@' . '123456',
            'Admin' . '@' . '123456',
            'Operador' . '@' . '123456',
        ];

        if (in_array($password, $forbiddenDefaults, true)) {
            throw new RuntimeException("{$environmentKey} não pode usar uma senha padrão histórica.");
        }

        return $password;
    }

    private function seedAccountants(PDO $pdo, int $tenantId): array
    {
        $accountants = [
            [
                'name' => 'Escritório Alpha Contabilidade',
                'crc' => 'SP-182736',
                'crc_status' => 'unknown',
                'email' => 'alpha.contabilidade@sincomercio.test',
                'phone' => '(16) 3333-1100',
            ],
            [
                'name' => 'Beta Consultoria Contábil',
                'crc' => 'SP-998872',
                'crc_status' => 'unknown',
                'email' => 'beta.contabilidade@sincomercio.test',
                'phone' => '(16) 3333-2200',
            ],
        ];

        $statement = $pdo->prepare(
            'INSERT INTO accountants (tenant_id, name, trade_name, crc, crc_number, crc_status, email, phone, responsible_name, status)
             VALUES (:tenant_id, :name, :trade_name, :crc, :crc_number, :crc_status, :email, :phone, :responsible_name, 1)
             ON DUPLICATE KEY UPDATE
                tenant_id = VALUES(tenant_id),
                name = VALUES(name),
                trade_name = VALUES(trade_name),
                crc = VALUES(crc),
                crc_number = VALUES(crc_number),
                crc_status = VALUES(crc_status),
                email = VALUES(email),
                phone = VALUES(phone),
                responsible_name = VALUES(responsible_name),
                status = VALUES(status)'
        );

        foreach ($accountants as $accountant) {
            $statement->execute([
                'tenant_id' => $tenantId,
                'name' => $accountant['name'],
                'trade_name' => $accountant['name'],
                'crc' => $accountant['crc'],
                'crc_number' => $accountant['crc'],
                'crc_status' => $accountant['crc_status'],
                'email' => $accountant['email'],
                'phone' => $accountant['phone'],
                'responsible_name' => null,
            ]);
        }

        $pdo->exec(
            "INSERT INTO accountant_contacts (tenant_id, accountant_id, name, email, phone, role, is_primary, status, created_at, updated_at)
             SELECT a.tenant_id, a.id, 'Contato principal', a.email, a.phone, 'principal', 1, 1, NOW(), NOW()
             FROM accountants a
             WHERE a.email IS NOT NULL
               AND a.email <> ''
               AND NOT EXISTS (
                    SELECT 1
                    FROM accountant_contacts ac
                    WHERE ac.tenant_id = a.tenant_id
                      AND ac.accountant_id = a.id
                      AND ac.email = a.email
               )"
        );

        $query = $pdo->prepare('SELECT id, crc FROM accountants WHERE tenant_id = :tenant_id');
        $query->execute(['tenant_id' => $tenantId]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $ids = [];

        foreach ($rows as $row) {
            $ids[(string) $row['crc']] = (int) $row['id'];
        }

        return $ids;
    }

    private function seedPermissions(PDO $pdo): void
    {
        $permissions = [
            Permissions::PANEL_SHZ_ACCESS => ['name' => 'Acesso ao painel SHZ', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::PANEL_TENANT_ACCESS => ['name' => 'Acesso ao painel do tenant', 'scope' => 'tenant', 'is_assignable' => 0],
            Permissions::SHZ_TENANTS_VIEW => ['name' => 'Visualizar tenants SHZ', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::SHZ_TENANTS_CREATE => ['name' => 'Provisionar tenants SHZ', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::SHZ_SERVER_VIEW => ['name' => 'Visualizar status de servidor SHZ', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::SHZ_LICENSES_VIEW => ['name' => 'Visualizar licenças SHZ', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::SHZ_TENANTS_IMPERSONATE => ['name' => 'Iniciar modo suporte em tenant', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::SHZ_USERS_RESET_PASSWORD => ['name' => 'Redefinir credenciais de usuários via suporte SHZ', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::USERS_VIEW => ['name' => 'Visualizar usuários', 'scope' => 'shared', 'is_assignable' => 1],
            Permissions::USERS_VIEW_ALL_TENANTS => ['name' => 'Visualizar usuários de todos os tenants', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::USERS_CREATE => ['name' => 'Criar usuários', 'scope' => 'shared', 'is_assignable' => 1],
            Permissions::USERS_CREATE_SUPER_ADMIN => ['name' => 'Criar usuários Super Admin', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::USERS_CREATE_ADMIN_SINDICATO => ['name' => 'Criar usuários Admin Sindicato', 'scope' => 'shared', 'is_assignable' => 1],
            Permissions::USERS_LIMIT_BYPASS => ['name' => 'Ignorar limite de usuários', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::USERS_UPDATE => ['name' => 'Editar usuários', 'scope' => 'shared', 'is_assignable' => 1],
            Permissions::USERS_STATUS_TOGGLE => ['name' => 'Alternar status de usuários', 'scope' => 'shared', 'is_assignable' => 1],
            Permissions::USERS_RESET_PASSWORD => ['name' => 'Resetar senha de usuários', 'scope' => 'shared', 'is_assignable' => 1],
            Permissions::USERS_BLOCK => ['name' => 'Bloquear usuários', 'scope' => 'shared', 'is_assignable' => 1],
            Permissions::SHZ_USER_PERMISSIONS_MANAGE => ['name' => 'Gerenciar permissões de usuários no Hub SHZ', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::TENANT_ADMIN => ['name' => 'Administração do tenant', 'scope' => 'tenant', 'is_assignable' => 0],
            Permissions::TENANT_DASHBOARD_VIEW => ['name' => 'Visualizar dashboard do tenant', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_ARRECADACAO_VIEW => ['name' => 'Visualizar módulo de arrecadação', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_ARRECADACAO_BANK_STATEMENT => ['name' => 'Consultar extrato bancário da arrecadação', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_ARRECADACAO_RECONCILE => ['name' => 'Executar e resolver conciliação bancária', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_CCT_VIEW => ['name' => 'Visualizar módulo de CCT', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_CCT_CREATE => ['name' => 'Criar regra de CCT', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_EMPRESAS => ['name' => 'Acessar feature contribuintes', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_ARRECADACAO => ['name' => 'Acessar feature arrecadação', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_CCT => ['name' => 'Acessar feature CCT', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_REPIS => ['name' => 'Acessar feature REPIS', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_ESCRITORIOS => ['name' => 'Acessar módulo escritórios', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_REGIONS => ['name' => 'Acessar módulo regiões', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_CNAES => ['name' => 'Acessar módulo CNAEs', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_BOLETOS => ['name' => 'Acessar módulo guias e boletos', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_CONTRIBUTION_TYPES => ['name' => 'Acessar módulo tipos de contribuição', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_CALCULATOR => ['name' => 'Acessar módulo calculadora sindical', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_DOCUMENTS => ['name' => 'Acessar módulo documentos', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_AUDIT => ['name' => 'Acessar módulo auditoria', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_RELATORIOS => ['name' => 'Acessar central de relatórios', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_FEATURE_MAILING => ['name' => 'Acessar módulo mala direta', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_SETTINGS_VIEW => ['name' => 'Visualizar configurações do sistema', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_SETTINGS_MANAGE => ['name' => 'Editar perfil institucional do sindicato', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_MASTER_DATA_VIEW => ['name' => 'Visualizar cadastros base', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_MASTER_DATA_MANAGE => ['name' => 'Gerenciar cadastros base', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_CONTRIBUINTES_VIEW => ['name' => 'Visualizar cadastro de contribuintes', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_CONTRIBUINTES_MANAGE => ['name' => 'Gerenciar cadastro de contribuintes', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_ESCRITORIOS_VIEW => ['name' => 'Visualizar escritórios de contabilidade', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_ESCRITORIOS_MANAGE => ['name' => 'Gerenciar escritórios de contabilidade', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_BOLETOS_VIEW => ['name' => 'Visualizar boletos e adimplência', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_BOLETOS_MANAGE => ['name' => 'Gerar e cancelar boletos', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_BOLETOS_PAYMENT => ['name' => 'Registrar baixa manual de boletos', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_BOLETOS_REMITTANCE => ['name' => 'Gerar e baixar remessas CNAB/SITCS', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_BOLETOS_RETURN => ['name' => 'Importar retornos CNAB/SITCS', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_BOLETOS_RECONCILE => ['name' => 'Conciliar divergências de retorno bancário', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_BOLETOS_INSTRUCTIONS => ['name' => 'Gerar instruções bancárias', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_BOLETOS_EMAIL => ['name' => 'Enviar boletos por e-mail', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_REPIS_VIEW => ['name' => 'Visualizar REPIS Gatekeeper', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_REPIS_VALIDATE => ['name' => 'Validar elegibilidade REPIS', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_REPIS_OVERRIDE => ['name' => 'Aplicar override manual REPIS', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_RELATORIOS_VIEW => ['name' => 'Visualizar relatórios financeiros e cadastrais', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_RELATORIOS_EXPORT => ['name' => 'Exportar relatórios financeiros e cadastrais', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_MAILING_VIEW => ['name' => 'Visualizar mala direta e destinatários', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_MAILING_EXPORT => ['name' => 'Exportar mala direta e imprimir etiquetas', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_MAILING_EMAIL => ['name' => 'Gerenciar campanhas de e-mail da mala direta', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_CONFIGURACOES_API_BANKING => ['name' => 'Configurar integrações bancárias via API', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_CONFIGURACOES_API_SINDG_CERTIFICATES => ['name' => 'Configurar integração com o sistema de certificados', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_CSV_IMPORT => ['name' => 'Importar e exportar CSV operacional', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_AUDIT_VIEW => ['name' => 'Visualizar auditoria do sindicato', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::TENANT_AUDIT_EXPORT => ['name' => 'Exportar auditoria do sindicato', 'scope' => 'tenant', 'is_assignable' => 1],
            Permissions::PLATFORM_AUDIT_VIEW => ['name' => 'Visualizar auditoria global SHZ', 'scope' => 'shz', 'is_assignable' => 0],
            Permissions::PLATFORM_AUDIT_EXPORT => ['name' => 'Exportar auditoria global SHZ', 'scope' => 'shz', 'is_assignable' => 0],
        ];

        $statement = $pdo->prepare(
            'INSERT INTO permissions (slug, name, scope, is_assignable)
             VALUES (:slug, :name, :scope, :is_assignable)
             ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                scope = VALUES(scope),
                is_assignable = VALUES(is_assignable)'
        );

        foreach ($permissions as $slug => $permission) {
            $statement->execute([
                'slug' => $slug,
                'name' => $permission['name'],
                'scope' => $permission['scope'],
                'is_assignable' => (int) $permission['is_assignable'],
            ]);
        }
    }

    private function seedRolePermissions(PDO $pdo): void
    {
        $permissionIds = $pdo->query('SELECT slug, id FROM permissions')->fetchAll(PDO::FETCH_KEY_PAIR);

        $map = [
            Roles::SUPER_ADMIN => Permissions::ALL,
            Roles::ADMIN_SINDICATO => [
                Permissions::PANEL_TENANT_ACCESS,
                Permissions::USERS_VIEW,
                Permissions::USERS_CREATE,
                Permissions::USERS_UPDATE,
                Permissions::USERS_STATUS_TOGGLE,
                Permissions::USERS_RESET_PASSWORD,
                Permissions::USERS_BLOCK,
                Permissions::TENANT_ADMIN,
                Permissions::TENANT_DASHBOARD_VIEW,
                Permissions::TENANT_ARRECADACAO_VIEW,
                Permissions::TENANT_ARRECADACAO_BANK_STATEMENT,
                Permissions::TENANT_ARRECADACAO_RECONCILE,
                Permissions::TENANT_CCT_VIEW,
                Permissions::TENANT_CCT_CREATE,
                Permissions::TENANT_FEATURE_EMPRESAS,
                Permissions::TENANT_CONTRIBUINTES_VIEW,
                Permissions::TENANT_CONTRIBUINTES_MANAGE,
                Permissions::TENANT_FEATURE_ESCRITORIOS,
                Permissions::TENANT_ESCRITORIOS_VIEW,
                Permissions::TENANT_ESCRITORIOS_MANAGE,
                Permissions::TENANT_FEATURE_ARRECADACAO,
                Permissions::TENANT_FEATURE_CCT,
                Permissions::TENANT_FEATURE_REPIS,
                Permissions::TENANT_REPIS_VIEW,
                Permissions::TENANT_REPIS_VALIDATE,
                Permissions::TENANT_REPIS_OVERRIDE,
                Permissions::TENANT_FEATURE_REGIONS,
                Permissions::TENANT_FEATURE_CNAES,
                Permissions::TENANT_FEATURE_BOLETOS,
                Permissions::TENANT_BOLETOS_VIEW,
                Permissions::TENANT_BOLETOS_MANAGE,
                Permissions::TENANT_BOLETOS_PAYMENT,
                Permissions::TENANT_BOLETOS_REMITTANCE,
                Permissions::TENANT_BOLETOS_RETURN,
                Permissions::TENANT_BOLETOS_RECONCILE,
                Permissions::TENANT_BOLETOS_INSTRUCTIONS,
                Permissions::TENANT_BOLETOS_EMAIL,
                Permissions::TENANT_FEATURE_CONTRIBUTION_TYPES,
                Permissions::TENANT_FEATURE_CALCULATOR,
                Permissions::TENANT_FEATURE_DOCUMENTS,
                Permissions::TENANT_FEATURE_AUDIT,
                Permissions::TENANT_FEATURE_RELATORIOS,
                Permissions::TENANT_FEATURE_MAILING,
                Permissions::TENANT_AUDIT_VIEW,
                Permissions::TENANT_AUDIT_EXPORT,
                Permissions::TENANT_SETTINGS_VIEW,
                Permissions::TENANT_SETTINGS_MANAGE,
                Permissions::TENANT_MASTER_DATA_VIEW,
                Permissions::TENANT_MASTER_DATA_MANAGE,
                Permissions::TENANT_RELATORIOS_VIEW,
                Permissions::TENANT_RELATORIOS_EXPORT,
                Permissions::TENANT_MAILING_VIEW,
                Permissions::TENANT_MAILING_EXPORT,
                Permissions::TENANT_MAILING_EMAIL,
                Permissions::TENANT_CONFIGURACOES_API_BANKING,
                Permissions::TENANT_CONFIGURACOES_API_SINDG_CERTIFICATES,
                Permissions::TENANT_CSV_IMPORT,
            ],
            Roles::OPERADOR_SINDICATO => [
                Permissions::PANEL_TENANT_ACCESS,
                Permissions::TENANT_DASHBOARD_VIEW,
                Permissions::USERS_VIEW,
                Permissions::TENANT_FEATURE_EMPRESAS,
                Permissions::TENANT_CONTRIBUINTES_VIEW,
                Permissions::TENANT_FEATURE_ESCRITORIOS,
                Permissions::TENANT_ESCRITORIOS_VIEW,
                Permissions::TENANT_FEATURE_REGIONS,
                Permissions::TENANT_FEATURE_CNAES,
                Permissions::TENANT_FEATURE_CONTRIBUTION_TYPES,
                Permissions::TENANT_FEATURE_ARRECADACAO,
                Permissions::TENANT_ARRECADACAO_VIEW,
                Permissions::TENANT_MASTER_DATA_VIEW,
                Permissions::TENANT_CCT_VIEW,
                Permissions::TENANT_FEATURE_CCT,
                Permissions::TENANT_FEATURE_BOLETOS,
                Permissions::TENANT_BOLETOS_VIEW,
                Permissions::TENANT_FEATURE_AUDIT,
                Permissions::TENANT_AUDIT_VIEW,
                Permissions::TENANT_REPIS_VIEW,
                Permissions::TENANT_FEATURE_RELATORIOS,
                Permissions::TENANT_RELATORIOS_VIEW,
                Permissions::TENANT_FEATURE_MAILING,
                Permissions::TENANT_MAILING_VIEW,
            ],
        ];

        $insert = $pdo->prepare(
            'INSERT INTO role_permissions (role, permission_id)
             VALUES (:role, :permission_id)
             ON DUPLICATE KEY UPDATE role = VALUES(role)'
        );

        foreach ($map as $role => $slugs) {
            foreach ($slugs as $slug) {
                if (!isset($permissionIds[$slug])) {
                    continue;
                }

                $insert->execute([
                    'role' => $role,
                    'permission_id' => (int) $permissionIds[$slug],
                ]);
            }
        }
    }

    private function seedTenantLimits(PDO $pdo, int $tenantId): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO tenant_limits (tenant_id, max_users, max_companies, subscription_expires_at)
             VALUES (:tenant_id, :max_users, :max_companies, :subscription_expires_at)
             ON DUPLICATE KEY UPDATE
                max_users = VALUES(max_users),
                max_companies = VALUES(max_companies),
                subscription_expires_at = VALUES(subscription_expires_at)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'max_users' => 20,
            'max_companies' => 500,
            'subscription_expires_at' => date('Y-m-d H:i:s', strtotime('+12 months')),
        ]);
    }

    private function seedCompanies(PDO $pdo, int $tenantId, array $accountantIds): void
    {
        $companies = [
            [
                'cnpj' => '45.231.987/0001-10',
                'ie' => '181.234.567.110',
                'nire' => '35209910001',
                'razao_social' => 'Aurora Modas Comercio Ltda',
                'nome_fantasia' => 'Aurora Modas',
                'regime_apuracao' => 'Simples Nacional',
                'id_contador' => $accountantIds['SP-182736'] ?? null,
                'status_repis' => 1,
            ],
            [
                'cnpj' => '08.765.432/0001-55',
                'ie' => '181.987.654.220',
                'nire' => '35209910002',
                'razao_social' => 'Mercantil Santa Lucia S.A.',
                'nome_fantasia' => 'Santa Lucia Market',
                'regime_apuracao' => 'Lucro Presumido',
                'id_contador' => $accountantIds['SP-998872'] ?? null,
                'status_repis' => 0,
            ],
            [
                'cnpj' => '61.908.123/0001-76',
                'ie' => '181.345.908.330',
                'nire' => '35209910003',
                'razao_social' => 'Noroeste Distribuidora de Alimentos Ltda',
                'nome_fantasia' => 'Noroeste Distribuidora',
                'regime_apuracao' => 'Lucro Real',
                'id_contador' => $accountantIds['SP-182736'] ?? null,
                'status_repis' => 1,
            ],
        ];

        $statement = $pdo->prepare(
            'INSERT INTO companies (tenant_id, cnpj, ie, nire, razao_social, nome_fantasia, address_data, id_contador, status_repis)
             VALUES (:tenant_id, :cnpj, :ie, :nire, :razao_social, :nome_fantasia, :address_data, :id_contador, :status_repis)
             ON DUPLICATE KEY UPDATE
                tenant_id = VALUES(tenant_id),
                ie = VALUES(ie),
                nire = VALUES(nire),
                razao_social = VALUES(razao_social),
                nome_fantasia = VALUES(nome_fantasia),
                address_data = VALUES(address_data),
                id_contador = VALUES(id_contador),
                status_repis = VALUES(status_repis)'
        );

        foreach ($companies as $company) {
            // O regime de apuração fica no JSON enquanto a tabela não possui coluna dedicada.
            $addressData = [
                'cidade' => 'Araraquara',
                'uf' => 'SP',
                'regime_apuracao' => $company['regime_apuracao'],
            ];

            $statement->execute([
                'tenant_id' => $tenantId,
                'cnpj' => $company['cnpj'],
                'ie' => $company['ie'],
                'nire' => $company['nire'],
                'razao_social' => $company['razao_social'],
                'nome_fantasia' => $company['nome_fantasia'],
                'address_data' => json_encode($addressData, JSON_UNESCAPED_UNICODE),
                'id_contador' => $company['id_contador'],
                'status_repis' => $company['status_repis'],
            ]);
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    (new DatabaseSeeder())->run();
    echo "Seeds executados com sucesso.\n";
}
