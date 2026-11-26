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

/**
 * Seeder isolado para popular um tenant fictício de demonstração
 * (shz-marketing-demo), usado exclusivamente para gerar screenshots de
 * marketing da página de produto. NÃO é o seeder de bootstrap de dev
 * (isso é DatabaseSeeder.php) e não deve ser confundido com ele.
 *
 * Regra inegociável: isolamento total do tenant real 13 (Sincomercio
 * Araraquara), do tenant 12, do tenant 9 (homologação) e do tenant 40
 * (fixture da auditoria de segurança). Ver docs/features/2026-08-17_marketing-demo-seeder.md.
 *
 * Uso:
 *   php app/Database/Seeds/MarketingDemoSeeder.php               (modo resumo, não escreve nada)
 *   php app/Database/Seeds/MarketingDemoSeeder.php --confirm      (executa de verdade)
 *   php app/Database/Seeds/MarketingDemoSeeder.php --confirm --reset  (apaga e repopula o tenant demo)
 *
 * Exige no ambiente: APP_ENV=development e SINDG_ALLOW_MARKETING_DEMO_SEEDING=true
 * (variável própria, distinta da SINDG_ALLOW_DEMO_SEEDING do DatabaseSeeder.php).
 */
final class MarketingDemoSeeder
{
    private const TENANT_SUBDOMINIO = 'shz-marketing-demo';

    /**
     * Nome exibido no tenant: fictício, mas propositalmente "apresentável" —
     * o objetivo final deste tenant é aparecer em screenshots de marketing,
     * então o nome não deve carregar rótulos como "demo"/"teste" na tela
     * (isso fica só no subdomínio, que nunca aparece nas telas internas).
     */
    private const TENANT_NAME = 'Sindicato do Comércio Varejista de Vale Dourado';

    /** IDs de tenants reais/sensíveis conhecidos neste banco — nunca tocar. */
    private const FORBIDDEN_TENANT_IDS = [9, 12, 13, 40];

    /**
     * Slugs que o admin@shzmarketingdemo.test precisa ter para ver as 7 telas.
     * O admin_sindicato recebe todos eles no mapa de DatabaseSeeder::seedRolePermissions().
     */
    private const REQUIRED_PERMISSION_SLUGS_ADMIN = [
        Permissions::PANEL_TENANT_ACCESS,
        Permissions::TENANT_DASHBOARD_VIEW,
        Permissions::TENANT_FEATURE_ARRECADACAO,
        Permissions::TENANT_ARRECADACAO_VIEW,
        Permissions::TENANT_FEATURE_RELATORIOS,
        Permissions::TENANT_RELATORIOS_VIEW,
        Permissions::TENANT_FEATURE_EMPRESAS,
        Permissions::TENANT_CONTRIBUINTES_VIEW,
        Permissions::TENANT_FEATURE_BOLETOS,
        Permissions::TENANT_BOLETOS_VIEW,
        Permissions::TENANT_FEATURE_MAILING,
        Permissions::TENANT_MAILING_VIEW,
        Permissions::TENANT_FEATURE_REPIS,
        Permissions::TENANT_REPIS_VIEW,
    ];

    /**
     * Slugs que o operador@shzmarketingdemo.test tem hoje neste banco.
     * NOTA: DatabaseSeeder::seedRolePermissions() não dá TENANT_FEATURE_REPIS
     * a operador_sindicato (só a admin_sindicato) — assimetria pré-existente,
     * fora do escopo deste seeder. Na prática o operador demo não vê a tela
     * REPIS; use o login admin para esse screenshot. Ver
     * docs/features/2026-08-17_marketing-demo-seeder.md.
     */
    private const REQUIRED_PERMISSION_SLUGS_OPERADOR = [
        Permissions::PANEL_TENANT_ACCESS,
        Permissions::TENANT_DASHBOARD_VIEW,
        Permissions::TENANT_FEATURE_ARRECADACAO,
        Permissions::TENANT_ARRECADACAO_VIEW,
        Permissions::TENANT_FEATURE_RELATORIOS,
        Permissions::TENANT_RELATORIOS_VIEW,
        Permissions::TENANT_FEATURE_EMPRESAS,
        Permissions::TENANT_CONTRIBUINTES_VIEW,
        Permissions::TENANT_FEATURE_BOLETOS,
        Permissions::TENANT_BOLETOS_VIEW,
        Permissions::TENANT_FEATURE_MAILING,
        Permissions::TENANT_MAILING_VIEW,
        Permissions::TENANT_REPIS_VIEW,
    ];

    private const CITIES = [
        ['name' => 'Vale Dourado', 'uf' => 'SP'],
        ['name' => 'Serra Alta do Rio', 'uf' => 'SP'],
        ['name' => 'Campo Novo das Palmeiras', 'uf' => 'SP'],
        ['name' => 'Boa Vista do Ipê', 'uf' => 'SP'],
        ['name' => 'Ribeirão Claro Paulista', 'uf' => 'SP'],
        ['name' => 'Monte Verde Paulista', 'uf' => 'SP'],
        ['name' => 'Águas do Progresso', 'uf' => 'MG'],
        ['name' => 'Santa Fé dos Coqueiros', 'uf' => 'MG'],
        ['name' => 'Cachoeira Dourada do Sul', 'uf' => 'MG'],
        ['name' => 'Porto Novo das Flores', 'uf' => 'MG'],
    ];

    private const ACTIVITIES = [
        ['cnae' => '47.11-3-01', 'desc' => 'Comércio varejista de mercadorias em geral'],
        ['cnae' => '47.81-4-00', 'desc' => 'Comércio varejista de artigos do vestuário'],
        ['cnae' => '47.53-9-00', 'desc' => 'Comércio varejista de material elétrico'],
        ['cnae' => '47.72-5-00', 'desc' => 'Comércio varejista de cosméticos e perfumaria'],
        ['cnae' => '47.89-0-99', 'desc' => 'Comércio varejista de outros produtos não especificados'],
        ['cnae' => '56.11-2-01', 'desc' => 'Restaurantes e similares'],
        ['cnae' => '47.51-2-01', 'desc' => 'Comércio varejista de equipamentos de informática'],
        ['cnae' => '47.63-6-01', 'desc' => 'Comércio varejista de artigos esportivos'],
        ['cnae' => '47.44-0-99', 'desc' => 'Comércio varejista de materiais de construção'],
        ['cnae' => '47.29-6-99', 'desc' => 'Comércio varejista de produtos alimentícios em geral'],
        ['cnae' => '95.21-5-00', 'desc' => 'Reparação de equipamentos eletrônicos de uso pessoal'],
        ['cnae' => '47.61-0-03', 'desc' => 'Comércio varejista de artigos de papelaria'],
    ];

    private const REGIMES = ['Simples Nacional', 'Lucro Presumido', 'Lucro Real', 'Indefinido'];

    private const COMPANY_SIZES = [
        ['acronym' => 'MEI', 'name' => 'Microempreendedor Individual', 'display_order' => 10],
        ['acronym' => 'ME', 'name' => 'Microempresa', 'display_order' => 20],
        ['acronym' => 'EPP', 'name' => 'Empresa de Pequeno Porte', 'display_order' => 30],
        ['acronym' => 'DEMAIS', 'name' => 'Demais', 'display_order' => 40],
        ['acronym' => 'INDEF', 'name' => 'Indefinido', 'display_order' => 900],
    ];

    /** Ciclo de porte por empresa: pesa ME/EPP (permitidos no REPIS) mais que os demais. */
    private const COMPANY_SIZE_CYCLE = ['ME', 'EPP', 'ME', 'MEI', 'EPP', 'ME', 'DEMAIS', 'EPP', 'ME', 'INDEF'];

    /** Portes liberados para REPIS neste tenant demo (ver ComplianceService::evaluateRepis). */
    private const REPIS_ALLOWED_SIZES = ['ME', 'EPP'];

    private const ACCOUNTANTS = [
        ['name' => 'Contábil Vale Dourado Assessoria Ltda', 'trade' => 'Contábil Vale Dourado', 'crc' => 'SP-201001', 'doc_type' => 'cnpj', 'cnpj_seed' => 9001, 'email' => 'contato@contabilvaledourado.test', 'phone' => '(16) 3300-1001'],
        ['name' => 'Prisma Contabilidade e Gestão Ltda', 'trade' => 'Prisma Contabilidade', 'crc' => 'SP-201002', 'doc_type' => 'cnpj', 'cnpj_seed' => 9002, 'email' => 'contato@prismacontabil.test', 'phone' => '(16) 3300-1002'],
        ['name' => 'Horizonte Assessoria Contábil Ltda', 'trade' => 'Horizonte Assessoria', 'crc' => 'MG-301003', 'doc_type' => 'cnpj', 'cnpj_seed' => 9003, 'email' => 'contato@horizonteassessoria.test', 'phone' => '(34) 3300-1003'],
        ['name' => 'Referência Contábil Empresarial Ltda', 'trade' => 'Referência Contábil', 'crc' => 'MG-301004', 'doc_type' => 'cnpj', 'cnpj_seed' => 9004, 'email' => 'contato@referenciacontabil.test', 'phone' => '(34) 3300-1004'],
        ['name' => 'Fulano de Tal - Contabilidade Autônoma', 'trade' => 'Fulano de Tal Contabilidade', 'crc' => 'SP-201005', 'doc_type' => 'cpf', 'cnpj_seed' => null, 'email' => 'fulano.detal@contabilautonomo.test', 'phone' => '(16) 99900-1005'],
    ];

    /**
     * Arquétipos de empresas fictícias. Índices COMPANY_INDEX_NO_RATE/
     * COMPANY_INDEX_INCOMPLETE/COMPANY_INDEX_API_ERROR carregam cenários
     * deliberados de diagnóstico (ver planCompanies()/planBoletos()).
     */
    private const COMPANY_NAMES = [
        ['razao' => 'Nova Aurora Confecções Comércio Ltda', 'fantasia' => 'Nova Aurora Confecções'],
        ['razao' => 'Bazar Estrela Dourada Comércio Ltda', 'fantasia' => 'Bazar Estrela Dourada'],
        ['razao' => 'Mercadão Vale Verde Ltda', 'fantasia' => 'Mercadão Vale Verde'],
        ['razao' => 'Casa do Construtor Rio Claro Ltda', 'fantasia' => 'Casa do Construtor'],
        ['razao' => 'Ótica Visão Clara Comércio Ltda', 'fantasia' => 'Ótica Visão Clara'],
        ['razao' => 'Padaria Pão Nosso Ltda', 'fantasia' => 'Padaria Pão Nosso'],
        ['razao' => 'Farmácia Bem Estar Comercial Ltda', 'fantasia' => 'Farmácia Bem Estar'],
        ['razao' => 'Livraria Página Feliz Ltda', 'fantasia' => 'Livraria Página Feliz'],
        ['razao' => 'Móveis Conforto Lar Ltda', 'fantasia' => 'Móveis Conforto Lar'],
        ['razao' => 'Eletrônicos TechPonto Comércio Ltda', 'fantasia' => 'TechPonto'],
        ['razao' => 'Papelaria Criativa Comércio Ltda', 'fantasia' => 'Papelaria Criativa'],
        ['razao' => 'Restaurante Sabor Caseiro Ltda', 'fantasia' => 'Sabor Caseiro'],
        ['razao' => 'Boutique Elegance Comércio de Roupas Ltda', 'fantasia' => 'Boutique Elegance'],
        ['razao' => 'Pet Shop Amigo Fiel Comércio Ltda', 'fantasia' => 'Amigo Fiel Pet Shop'],
        ['razao' => 'Auto Peças Veloz Comércio Ltda', 'fantasia' => 'Auto Peças Veloz'],
        ['razao' => 'Doceria Doce Encanto Ltda', 'fantasia' => 'Doce Encanto'],
        ['razao' => 'Perfumaria Essência Pura Comércio Ltda', 'fantasia' => 'Essência Pura'],
        ['razao' => 'Calçados Passo Certo Comércio Ltda', 'fantasia' => 'Passo Certo'],
        ['razao' => 'Materiais de Construção Alicerce Ltda', 'fantasia' => 'Alicerce Materiais'],
        ['razao' => 'Supermercado Economia Real Ltda', 'fantasia' => 'Economia Real'],
        ['razao' => 'Confeitaria Sabor & Arte Ltda', 'fantasia' => 'Sabor & Arte'],
        ['razao' => 'Comércio Geral Novo Horizonte Ltda', 'fantasia' => 'Novo Horizonte'],
        ['razao' => 'Armarinhos Linha Fina Ltda', 'fantasia' => 'Linha Fina Armarinhos'],
        ['razao' => 'Mercearia Bom Preço Ltda', 'fantasia' => 'Bom Preço'],
        ['razao' => 'Loja de Presentes Encanto Doce Ltda', 'fantasia' => 'Encanto Doce Presentes'],
        ['razao' => 'Bicicletaria Pedal Forte Ltda', 'fantasia' => 'Pedal Forte'],
        ['razao' => 'Floricultura Jardim Alegre Ltda', 'fantasia' => 'Jardim Alegre'],
        ['razao' => 'Relojoaria Ponto Certo Comércio Ltda', 'fantasia' => 'Ponto Certo Relojoaria'],
        ['razao' => 'Loja de Tecidos Fio de Ouro Ltda', 'fantasia' => 'Fio de Ouro'],
        ['razao' => 'Colchões Bom Sono Comércio Ltda', 'fantasia' => 'Bom Sono Colchões'],
        ['razao' => 'Utilidades Domésticas Casa Cheia Ltda', 'fantasia' => 'Casa Cheia'],
        ['razao' => 'Loja de Brinquedos Mundo Encantado Ltda', 'fantasia' => 'Mundo Encantado'],
        ['razao' => 'Sapataria Conserta Tudo Ltda', 'fantasia' => 'Conserta Tudo Sapataria'],
        ['razao' => 'Distribuidora de Bebidas Fonte Clara Ltda', 'fantasia' => 'Fonte Clara Distribuidora'],
        ['razao' => 'Loja de Instrumentos Musicais Acorde Certo Ltda', 'fantasia' => 'Acorde Certo'],
        ['razao' => 'Confecções Malha Fina Comércio Ltda', 'fantasia' => 'Malha Fina'],
        ['razao' => 'Casa de Ração Amigo Bicho Ltda', 'fantasia' => 'Amigo Bicho'],
        ['razao' => 'Loja de Informática Byte Certo Ltda', 'fantasia' => 'Byte Certo'],
        ['razao' => 'Armazém Sabor da Terra Ltda', 'fantasia' => 'Sabor da Terra'],
        ['razao' => 'Loja de Artigos Religiosos Fé e Luz Ltda', 'fantasia' => 'Fé e Luz'],
        ['razao' => 'Distribuidora de Cosméticos Beleza Rara Ltda', 'fantasia' => 'Beleza Rara'],
        ['razao' => 'Loja de Ferragens Martelo de Ouro Ltda', 'fantasia' => 'Martelo de Ouro'],
        ['razao' => 'Confeitaria Ponto do Bolo Ltda', 'fantasia' => 'Ponto do Bolo'],
        ['razao' => 'Loja de Roupas Infantis Pequeno Príncipe Ltda', 'fantasia' => 'Pequeno Príncipe'],
        ['razao' => 'Distribuidora de Papelaria Escrita Certa Ltda', 'fantasia' => 'Escrita Certa'],
        ['razao' => 'Casa do Pescador Ltda', 'fantasia' => 'Casa do Pescador'],
        ['razao' => 'Loja de Artigos para Festa Alegria Total Ltda', 'fantasia' => 'Alegria Total'],
        ['razao' => 'Mercado Central Vale Dourado Ltda', 'fantasia' => 'Mercado Central'],
        ['razao' => 'Loja de Móveis Planejados Espaço Ideal Ltda', 'fantasia' => 'Espaço Ideal'],
        ['razao' => 'Distribuidora de Frios e Laticínios Sabor Fresco Ltda', 'fantasia' => 'Sabor Fresco'],
        ['razao' => 'Loja de Artigos Esportivos Gol de Placa Ltda', 'fantasia' => 'Gol de Placa'],
        ['razao' => 'Papelaria e Presentes Trevo da Sorte Ltda', 'fantasia' => 'Trevo da Sorte'],
        ['razao' => 'Loja de Cortinas e Persianas Luz Suave Ltda', 'fantasia' => 'Luz Suave'],
        ['razao' => 'Distribuidora de Produtos de Limpeza Casa Limpa Ltda', 'fantasia' => 'Casa Limpa'],
        ['razao' => 'Loja de Artigos para Pesca e Camping Trilha Livre Ltda', 'fantasia' => 'Trilha Livre'],
        ['razao' => 'Confecções Ponto e Linha Comércio Ltda', 'fantasia' => 'Ponto e Linha'],
        ['razao' => 'Loja de Semijoias Brilho Real Ltda', 'fantasia' => 'Brilho Real'],
        ['razao' => 'Distribuidora de Autopeças Motor Forte Ltda', 'fantasia' => 'Motor Forte'],
        ['razao' => 'Loja de Artigos de Cama Mesa e Banho Aconchego Ltda', 'fantasia' => 'Aconchego'],
        ['razao' => 'Sorveteria Doce Verão Ltda', 'fantasia' => 'Doce Verão'],
        ['razao' => 'Loja de Materiais Elétricos Luz Certa Ltda', 'fantasia' => 'Luz Certa'],
        ['razao' => 'Distribuidora de Embalagens Empacota Bem Ltda', 'fantasia' => 'Empacota Bem'],
    ];

    private const CONTRIBUTION_TYPES = [
        ['description' => 'Contribuição Sindical Patronal', 'periodicity' => 'annual', 'required_cert' => 1, 'category' => 'patronal'],
        ['description' => 'Contribuição Assistencial Patronal', 'periodicity' => 'annual', 'required_cert' => 0, 'category' => 'sindical'],
        // Mensal — principal fonte de volume/organicidade dos gráficos (ver Fase C do plano).
        ['description' => 'Mensalidade Associativa', 'periodicity' => 'monthly', 'required_cert' => 0, 'category' => 'sindical'],
    ];

    private const MONTHLY_TYPE_INDEX = 2;

    private const EXERCISE_YEARS = [2023, 2024, 2025, 2026];

    private const CURRENT_EXERCISE_YEAR = 2026;

    /**
     * Exercício usado para calcular elegibilidade REPIS. Propositalmente o
     * último exercício fechado (2025), não o corrente (2026, ainda em
     * cobrança) — é como o gatekeeper REPIS é usado na prática (certificado
     * de um exercício encerrado, não de um ano ainda em aberto) e evita que
     * a tela fique com pouquíssimas empresas elegíveis só porque metade
     * dos boletos de 2026 ainda não venceu.
     */
    private const REPIS_TARGET_EXERCISE_YEAR = 2025;

    /** Índices 0-based em COMPANY_NAMES usados nos cenários de diagnóstico. */
    private const COMPANY_INDEX_NO_RATE = 20;
    private const COMPANY_INDEX_INCOMPLETE = 21;
    private const COMPANY_INDEX_API_ERROR = [4, 11];

    private PDO $pdo;

    /** @var array<string, int> */
    private array $ids = [];

    public function run(bool $confirm, bool $reset): void
    {
        $this->assertSeedingAllowed();

        $this->pdo = Database::getInstance()->getConnection();

        $existingTenantId = $this->findExistingTenantId();

        if ($existingTenantId !== null && !$reset) {
            if (!$confirm) {
                echo "Tenant '" . self::TENANT_SUBDOMINIO . "' já existe (id={$existingTenantId}).\n";
                echo "Rode com --confirm --reset para apagar e repopular, ou não faça nada se os dados já estão prontos.\n";
                return;
            }

            throw new RuntimeException(
                "Tenant '" . self::TENANT_SUBDOMINIO . "' já existe (id={$existingTenantId}). "
                . 'Use --confirm --reset para apagar e repopular, ou remova manualmente antes de confirmar.'
            );
        }

        $this->assertPermissionsBaseline();

        $plan = $this->buildPlan();

        if (!$confirm) {
            $this->printSummary($plan, $existingTenantId, $reset);
            return;
        }

        if ($existingTenantId !== null && $reset) {
            $this->resetTenantData($existingTenantId);
        }

        $this->persist($plan);
    }

    // ------------------------------------------------------------------
    // Segurança
    // ------------------------------------------------------------------

    private function assertSeedingAllowed(): void
    {
        $environment = strtolower(trim((string) getenv('APP_ENV')));
        $allowed = filter_var((string) getenv('SINDG_ALLOW_MARKETING_DEMO_SEEDING'), FILTER_VALIDATE_BOOLEAN);

        if ($environment !== 'development' || !$allowed) {
            throw new RuntimeException(
                'MarketingDemoSeeder bloqueado: exige APP_ENV=development e SINDG_ALLOW_MARKETING_DEMO_SEEDING=true.'
            );
        }
    }

    private function assertTenantIsSafe(int $tenantId, string $subdominio): void
    {
        if (in_array($tenantId, self::FORBIDDEN_TENANT_IDS, true)) {
            throw new RuntimeException(
                "Abortado: tenant_id={$tenantId} está na lista de tenants proibidos (reais/sensíveis)."
            );
        }

        if ($subdominio !== self::TENANT_SUBDOMINIO) {
            throw new RuntimeException(
                "Abortado: subdominio '{$subdominio}' inesperado (esperado '" . self::TENANT_SUBDOMINIO . "')."
            );
        }
    }

    private function findExistingTenantId(): ?int
    {
        $query = $this->pdo->prepare('SELECT id FROM tenants WHERE subdominio = :subdominio LIMIT 1');
        $query->execute(['subdominio' => self::TENANT_SUBDOMINIO]);
        $id = $query->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * Verifica (sem inserir) que a base de permissões globais já existe —
     * pré-requisito estabelecido pelo DatabaseSeeder.php ou pelas próprias
     * migrations. Este seeder nunca escreve em `permissions`/`role_permissions`.
     */
    private function assertPermissionsBaseline(): void
    {
        $perRole = [
            Roles::ADMIN_SINDICATO => self::REQUIRED_PERMISSION_SLUGS_ADMIN,
            Roles::OPERADOR_SINDICATO => self::REQUIRED_PERMISSION_SLUGS_OPERADOR,
        ];

        foreach ($perRole as $role => $requiredSlugs) {
            $placeholders = implode(',', array_fill(0, count($requiredSlugs), '?'));
            $query = $this->pdo->prepare(
                "SELECT p.slug FROM permissions p
                 INNER JOIN role_permissions rp ON rp.permission_id = p.id
                 WHERE rp.role = ? AND p.slug IN ({$placeholders})"
            );
            $query->execute(array_merge([$role], $requiredSlugs));
            $found = $query->fetchAll(PDO::FETCH_COLUMN);
            $missing = array_diff($requiredSlugs, $found);

            if ($missing !== []) {
                throw new RuntimeException(
                    "Base de permissões incompleta para o papel '{$role}': faltam " . implode(', ', $missing) . '. '
                    . 'Rode DatabaseSeeder.php uma vez neste banco para estabelecer as permissões base antes de usar o MarketingDemoSeeder.'
                );
            }
        }
    }

    // ------------------------------------------------------------------
    // Construção do plano (contagens/recipe — usado tanto no resumo quanto na execução real)
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function buildPlan(): array
    {
        $companies = $this->planCompanies();
        $companyContributionTypes = $this->planCompanyContributionTypes($companies);
        $boletos = $this->planBoletos($companies, $companyContributionTypes);
        $repisAuthorizations = $this->planRepisAuthorizations($companies, $boletos, $companyContributionTypes);
        $repisEligible = count(array_filter(
            $this->computeRepisEligibility($companies, $boletos, $companyContributionTypes)
        ));

        return [
            '_repis_eligible_count' => $repisEligible,
            'tenants' => 1,
            'users' => 2,
            'tenant_limits' => 1,
            'cities' => count(self::CITIES),
            'activities' => count(self::ACTIVITIES),
            'regimes' => count(self::REGIMES),
            'company_sizes' => count(self::COMPANY_SIZES),
            'banks' => 1,
            'bank_branches' => 1,
            'bank_accounts' => 1,
            'contribution_types' => count(self::CONTRIBUTION_TYPES),
            'contribution_rates' => (count(self::CONTRIBUTION_TYPES) - 1 + 12) * count(self::EXERCISE_YEARS),
            'accountants' => count(self::ACCOUNTANTS),
            'accountant_contacts' => count(self::ACCOUNTANTS),
            'companies' => $companies,
            'company_contribution_types' => $companyContributionTypes,
            'boletos' => $boletos,
            'bank_api_logs' => count(self::COMPANY_INDEX_API_ERROR),
            'mailing_email_templates' => 2,
            'repis_allowed_company_sizes' => count(self::REPIS_ALLOWED_SIZES),
            'repis_settings' => 1,
            'repis_authorizations' => $repisAuthorizations,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function planCompanies(): array
    {
        mt_srand(20260817);

        $companies = [];
        foreach (self::COMPANY_NAMES as $i => $names) {
            $cityIndex = $i % count(self::CITIES);
            $regimeIndex = $i % count(self::REGIMES);
            $sizeAcronym = self::COMPANY_SIZE_CYCLE[$i % count(self::COMPANY_SIZE_CYCLE)];
            $activityIndex = $i % count(self::ACTIVITIES);

            // Registro espalhado por ano E mês (não só ano) — senão a curva de
            // crescimento de contribuintes fica em degraus (todo mundo em março).
            $registeredYear = 2019 + ($i % 7); // 2019..2025
            $registeredMonth = 1 + (($i * 5) % 12);

            // Mês-aniversário da empresa: define quando cai o vencimento anual.
            // Independente do mês de registro para dar mais variedade de fase.
            $anniversaryMonth = 1 + (($i * 7 + 3) % 12);

            $isIncomplete = $i === self::COMPANY_INDEX_INCOMPLETE;
            $isNoRate = $i === self::COMPANY_INDEX_NO_RATE;

            $capitalSocial = $isNoRate
                ? 750000.00
                : round(15000 + (($i * 3733) % 435000), 2); // variado, determinístico

            $hasEmail = !$isIncomplete && ($i % 10) !== 3; // ~90% dos "completos" têm e-mail; incompleto nunca tem
            $cancelled = !$isIncomplete && ($i % 13) === 6; // ~1 a cada 13, dá curva de churn sem esvaziar a base

            $companies[] = [
                'index' => $i,
                'razao_social' => $names['razao'],
                'nome_fantasia' => $names['fantasia'],
                'cnpj' => $this->generateValidCnpj(1000 + $i),
                'city_index' => $isIncomplete ? null : $cityIndex,
                'regime_index' => $isIncomplete ? null : $regimeIndex,
                'size_acronym' => $isIncomplete ? null : $sizeAcronym,
                'activity_index' => $isIncomplete ? null : $activityIndex,
                'capital_social' => $isIncomplete ? null : $capitalSocial,
                'registered_year' => $registeredYear,
                'registered_month' => $registeredMonth,
                'anniversary_month' => $anniversaryMonth,
                'cancelled' => $cancelled,
                'has_email' => $hasEmail,
                'has_full_address' => !$isIncomplete,
                'direct_mail_enabled' => $hasEmail ? 1 : 0,
                'status_repis_legacy' => ($i % 3) !== 0 ? 1 : 0,
                'certificate_blocked' => $isIncomplete ? 1 : 0,
                'is_incomplete' => $isIncomplete,
                'is_no_rate' => $isNoRate,
                'accountant_index' => $i % (count(self::ACCOUNTANTS) - 1), // último contador é CPF autônomo, deixado para poucas
            ];
        }

        return $companies;
    }

    /**
     * @param list<array<string, mixed>> $companies
     * @return list<array{company_index: int, type_index: int}>
     */
    private function planCompanyContributionTypes(array $companies): array
    {
        $links = [];
        foreach ($companies as $company) {
            // Tipo 0 (sindical anual, obrigatória p/ certificado) e tipo 2
            // (mensalidade) valem para praticamente toda a base — é o volume
            // mensal contínuo que sustenta os gráficos (ver Fase C do plano).
            $links[] = ['company_index' => $company['index'], 'type_index' => 0];
            $links[] = ['company_index' => $company['index'], 'type_index' => self::MONTHLY_TYPE_INDEX];

            // ~70% também pagam a assistencial anual (tipo 1), pra dar variação
            // real quando o filtro de "Tipo de contribuição" é trocado.
            if (($company['index'] % 10) < 7) {
                $links[] = ['company_index' => $company['index'], 'type_index' => 1];
            }
        }

        return $links;
    }

    /**
     * @param list<array<string, mixed>> $companies
     * @param list<array{company_index: int, type_index: int}> $links
     * @return list<array<string, mixed>>
     */
    private function planBoletos(array $companies, array $links): array
    {
        mt_srand(20260817 + 1);

        $companiesByIndex = [];
        foreach ($companies as $company) {
            $companiesByIndex[$company['index']] = $company;
        }

        $boletos = [];
        foreach ($links as $link) {
            $company = $companiesByIndex[$link['company_index']];
            $typeIndex = $link['type_index'];
            $isMonthly = $typeIndex === self::MONTHLY_TYPE_INDEX;

            foreach (self::EXERCISE_YEARS as $year) {
                if ($year < $company['registered_year']) {
                    continue;
                }

                if ($company['is_incomplete'] && $year === self::CURRENT_EXERCISE_YEAR) {
                    continue; // cadastro incompleto: sem boleto no exercício corrente
                }

                if ($company['is_no_rate'] && $typeIndex === 0 && $year === self::CURRENT_EXERCISE_YEAR) {
                    continue; // sem tabela de valores cobrindo o capital_social no exercício corrente
                }

                $months = $isMonthly ? range(1, 12) : [null];

                foreach ($months as $month) {
                    // Empresa registrada no meio do ano: não gera mensalidade
                    // de meses anteriores ao registro dentro do próprio ano.
                    if ($isMonthly && $year === $company['registered_year'] && $month < $company['registered_month']) {
                        continue;
                    }

                    $bucketSeed = $isMonthly
                        ? ($company['index'] * 31 + $month * 7 + $year)
                        : ($company['index'] * 17 + $typeIndex * 5 + $year);

                    if ($isMonthly) {
                        $day = 5 + ($company['index'] % 20);
                        $dueDate = sprintf('%04d-%02d-%02d', $year, $month, $day);
                        $monthKey = $month;
                    } else {
                        // "Aniversário" nov/dez: a cobrança do exercício N sai ainda
                        // em nov/dez do ano civil N-1 (cobrança antecipada) — é o
                        // efeito descrito pelo usuário ("pagando o 2026 já em 2025").
                        $anniversary = $company['anniversary_month'];
                        $calendarYear = $anniversary >= 11 ? $year - 1 : $year;
                        $dueDate = sprintf('%04d-%02d-10', $calendarYear, $anniversary);
                        $monthKey = 0;
                    }

                    $isApiErrorDemo = !$isMonthly
                        && in_array($company['index'], self::COMPANY_INDEX_API_ERROR, true)
                        && $typeIndex === 0
                        && $year === self::CURRENT_EXERCISE_YEAR;

                    $baseAmount = $isMonthly ? 45 : 180;
                    $amount = round($baseAmount + (($company['index'] * 97 + $typeIndex * 53 + $year + ($month ?? 0) * 11) % ($isMonthly ? 260 : 2200)), 2);

                    if ($isApiErrorDemo) {
                        $boletos[] = [
                            'company_index' => $company['index'],
                            'type_index' => $typeIndex,
                            'year' => $year,
                            'month_key' => $monthKey,
                            'due_date' => $dueDate,
                            'amount' => $amount,
                            'status' => 'open',
                            'paid_at' => null,
                            'amount_paid' => null,
                            'bank_registration_method' => 'api',
                            'nosso_numero' => null,
                            'is_api_error_demo' => true,
                        ];

                        continue;
                    }

                    [$status, $paidAt, $amountPaid] = $this->decideBoletoStatus(
                        $year,
                        $dueDate,
                        $bucketSeed,
                        !$isMonthly // "recuperação" só modelada nos tipos anuais
                    );

                    $boletos[] = [
                        'company_index' => $company['index'],
                        'type_index' => $typeIndex,
                        'year' => $year,
                        'month_key' => $monthKey,
                        'due_date' => $dueDate,
                        'amount' => $amount,
                        'status' => $status,
                        'paid_at' => $paidAt,
                        'amount_paid' => $amountPaid,
                        'bank_registration_method' => 'cnab',
                        'nosso_numero' => sprintf('%08d', 100000 + count($boletos)),
                        'is_api_error_demo' => false,
                    ];
                }
            }
        }

        return $boletos;
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?float}
     */
    private function decideBoletoStatus(int $year, string $dueDate, int $bucketSeed, bool $allowLateRecovery): array
    {
        $today = new DateTimeImmutable('2026-08-17'); // data de referência estável do ambiente de dev
        $due = new DateTimeImmutable($dueDate);

        if ($year < self::CURRENT_EXERCISE_YEAR) {
            // Exercícios encerrados: majoritariamente pagos, poucos cancelados.
            $bucket = $bucketSeed % 20;
            if ($bucket === 0) {
                return ['cancelled', null, null];
            }

            $paidAt = $due->modify('+' . ($bucketSeed % 10) . ' days')->format('Y-m-d');
            return ['paid', $paidAt, null];
        }

        if ($due > $today) {
            // Ainda não venceu.
            return ['open', null, null];
        }

        // Já venceu no exercício corrente: mistura paga / vencida / parcial.
        $bucket = $bucketSeed % 10;
        if ($bucket < 6) {
            $paidAt = $due->modify('+' . ($bucketSeed % 12) . ' days')->format('Y-m-d');
            return ['paid', $paidAt, null];
        }

        if ($bucket < 8) {
            if ($allowLateRecovery && ($bucketSeed % 2) === 0) {
                // "Recuperação": o exercício continua ativo até o próximo ser
                // criado, então o pagamento tardio ainda entra nele — mesmo
                // cruzando a virada do ano civil (ver Fase C do plano).
                $candidate = $due->modify('+' . (60 + ($bucketSeed % 90)) . ' days');
                $paidAtDate = $candidate > $today ? $today : $candidate;
                return ['paid', $paidAtDate->format('Y-m-d'), null];
            }

            return ['open', null, null]; // vencido, ainda não pago
        }

        return ['partial', null, 'partial']; // amount_paid tratado separadamente (fração do valor)
    }

    /**
     * @param list<array<string, mixed>> $companies
     * @param list<array<string, mixed>> $boletos
     * @param list<array{company_index: int, type_index: int}> $links
     */
    private function planRepisAuthorizations(array $companies, array $boletos, array $links): int
    {
        // Uma linha por empresa (elegível ou não) — insertRepis() grava todas.
        return count($companies);
    }

    /**
     * Espelha as condições de ComplianceService::evaluateRepis() sobre os
     * dados que este próprio seeder está prestes a criar, para que o que
     * for gravado em repis_authorizations seja consistente com a realidade
     * seedada (não um valor pintado à parte).
     *
     * @param list<array<string, mixed>> $companies
     * @param list<array<string, mixed>> $boletos
     * @param list<array{company_index: int, type_index: int}> $links
     * @return array<int, bool> company_index => elegível
     */
    private function computeRepisEligibility(array $companies, array $boletos, array $links): array
    {
        $requiredTypeIndex = 0; // CONTRIBUTION_TYPES[0] tem required_cert = 1

        $linkedToRequiredType = [];
        foreach ($links as $link) {
            if ($link['type_index'] === $requiredTypeIndex) {
                $linkedToRequiredType[$link['company_index']] = true;
            }
        }

        $paidRequiredTargetYear = [];
        foreach ($boletos as $boleto) {
            if (
                $boleto['type_index'] === $requiredTypeIndex
                && $boleto['year'] === self::REPIS_TARGET_EXERCISE_YEAR
                && $boleto['status'] === 'paid'
            ) {
                $paidRequiredTargetYear[$boleto['company_index']] = true;
            }
        }

        $eligibility = [];
        foreach ($companies as $company) {
            $eligible = !$company['is_incomplete']
                && $company['capital_social'] !== null && $company['capital_social'] > 0
                && in_array($company['size_acronym'], self::REPIS_ALLOWED_SIZES, true)
                && ($linkedToRequiredType[$company['index']] ?? false)
                && ($paidRequiredTargetYear[$company['index']] ?? false);

            $eligibility[$company['index']] = $eligible;
        }

        return $eligibility;
    }

    // ------------------------------------------------------------------
    // Resumo (dry-run)
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $plan
     */
    private function printSummary(array $plan, ?int $existingTenantId, bool $reset): void
    {
        echo "=== MarketingDemoSeeder — modo resumo (nenhuma escrita realizada) ===\n\n";
        echo 'Subdomínio: ' . self::TENANT_SUBDOMINIO . "\n";
        echo 'Nome do tenant: ' . self::TENANT_NAME . "\n";

        if ($existingTenantId !== null) {
            echo "Tenant já existe (id={$existingTenantId}) — rodar com --confirm --reset apagaria e repopularia.\n";
        } else {
            $prospective = $this->prospectiveTenantId();
            echo "Tenant ainda não existe. Próximo id AUTO_INCREMENT provável em tenants: {$prospective} (não garantido).\n";
        }

        echo "\nContagem planejada por tabela:\n";
        foreach ($plan as $table => $value) {
            if (str_starts_with($table, '_')) {
                continue; // metadados de exibição, não uma tabela
            }
            $count = is_array($value) ? count($value) : $value;
            echo str_pad($table, 32) . $count . "\n";
        }

        echo "\nCenários de diagnóstico incluídos:\n";
        echo "  - 1 empresa (índice " . self::COMPANY_INDEX_NO_RATE . ") sem tabela de valores no exercício corrente → 'Sem valor CCT'\n";
        echo "  - 1 empresa (índice " . self::COMPANY_INDEX_INCOMPLETE . ") com cadastro incompleto e sem boleto no exercício corrente → 'Cadastro inválido' / 'Sem boleto'\n";
        echo '  - ' . count(self::COMPANY_INDEX_API_ERROR) . " boletos com erro de API simulado (sem chamada real — ver nota de segurança no plano) → 'Erro bancário'\n";
        echo '  - REPIS (exercício ' . self::REPIS_TARGET_EXERCISE_YEAR . '): ' . $plan['_repis_eligible_count'] . ' de ' . count($plan['companies']) . " empresas elegíveis, o resto inelegível por motivos variados (porte, cadastro, contribuição pendente).\n";

        echo "\nPara executar de verdade: --confirm (requer APP_ENV=development e SINDG_ALLOW_MARKETING_DEMO_SEEDING=true).\n";
    }

    private function prospectiveTenantId(): int
    {
        $row = $this->pdo->query("SHOW TABLE STATUS LIKE 'tenants'")->fetch(PDO::FETCH_ASSOC);
        return (int) ($row['Auto_increment'] ?? 0);
    }

    // ------------------------------------------------------------------
    // Execução real
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $plan
     */
    private function persist(array $plan): void
    {
        Logger::write('MarketingDemoSeeder execution started', 'INFO');
        $this->pdo->beginTransaction();

        try {
            $tenantId = $this->insertTenant();
            $this->assertTenantIsSafe($tenantId, self::TENANT_SUBDOMINIO);

            $this->insertTenantLimits($tenantId);
            $password = $this->insertUsers($tenantId);

            $this->ids['cities'] = $this->insertLookup($tenantId, 'cities', self::CITIES, static fn (array $row): array => [
                'name' => $row['name'],
                'uf' => $row['uf'],
            ]);

            $this->ids['activities'] = $this->insertLookup($tenantId, 'activities', self::ACTIVITIES, static fn (array $row): array => [
                'cnae_code' => $row['cnae'],
                'description' => $row['desc'],
            ]);

            $this->ids['regimes'] = $this->insertLookup($tenantId, 'regimes', array_map(static fn (string $name): array => ['name' => $name], self::REGIMES), static fn (array $row): array => [
                'name' => $row['name'],
            ]);

            $this->ids['company_sizes_by_acronym'] = $this->insertCompanySizes($tenantId);

            [$bankId, $branchId, $bankAccountId] = $this->insertBanking($tenantId);

            $this->ids['contribution_types'] = $this->insertContributionTypes($tenantId, $bankAccountId);
            $this->ids['contribution_rates'] = $this->insertContributionRates($tenantId);

            $this->ids['accountants'] = $this->insertAccountants($tenantId);

            $companiesPlan = $plan['companies'];
            $this->ids['companies'] = $this->insertCompanies($tenantId, $companiesPlan);

            $this->insertCompanyContributionTypes($tenantId, $plan['company_contribution_types']);
            $this->insertBoletos($tenantId, $bankAccountId, $plan['boletos']);
            $this->insertRepis($tenantId, $companiesPlan, $plan['boletos'], $plan['company_contribution_types']);
            $this->insertMailingTemplates($tenantId);

            $this->pdo->commit();
            Logger::write('MarketingDemoSeeder execution completed', 'INFO', ['tenant_id' => $tenantId]);

            echo "Tenant de demonstração criado com sucesso (tenant_id={$tenantId}, subdominio='" . self::TENANT_SUBDOMINIO . "').\n";
            echo "admin@shzmarketingdemo.test / senha: {$password}\n";
            echo "operador@shzmarketingdemo.test / mesma senha acima (anote agora — não será exibida de novo).\n";
            echo "Anote a senha e troque-a depois da sessão de prints.\n";
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            Logger::write('MarketingDemoSeeder execution failed', 'ERROR', ['error' => $exception->getMessage()]);
            throw $exception;
        }
    }

    private function insertTenant(): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO tenants (uuid, name, cnpj, logo, subdominio, status, features)
             VALUES (:uuid, :name, :cnpj, NULL, :subdominio, 1, :features)'
        );
        $statement->execute([
            'uuid' => $this->uuidV4(),
            'name' => self::TENANT_NAME,
            'cnpj' => $this->generateValidCnpj(99000),
            'subdominio' => self::TENANT_SUBDOMINIO,
            'features' => json_encode(
                ['empresas', 'arrecadacao', 'boletos', 'relatorios', 'mailing', 'repis', 'master_data', 'regions', 'cnaes', 'contribution_types'],
                JSON_UNESCAPED_UNICODE
            ),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function insertTenantLimits(int $tenantId): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO tenant_limits (tenant_id, max_users, max_companies, subscription_expires_at)
             VALUES (:tenant_id, 10, 100, :expires)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'expires' => (new DateTimeImmutable('2026-08-17'))->modify('+12 months')->format('Y-m-d H:i:s'),
        ]);
    }

    private function insertUsers(int $tenantId): string
    {
        $password = $this->generateStrongPassword();
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $statement = $this->pdo->prepare(
            'INSERT INTO users (tenant_id, name, email, password, role, status)
             VALUES (:tenant_id, :name, :email, :password, :role, 1)'
        );

        $statement->execute([
            'tenant_id' => $tenantId,
            'name' => 'Admin Demo Marketing',
            'email' => 'admin@shzmarketingdemo.test',
            'password' => $hash,
            'role' => Roles::ADMIN_SINDICATO,
        ]);

        $statement->execute([
            'tenant_id' => $tenantId,
            'name' => 'Operador Demo Marketing',
            'email' => 'operador@shzmarketingdemo.test',
            'password' => $hash,
            'role' => Roles::OPERADOR_SINDICATO,
        ]);

        return $password;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param callable(array<string, mixed>): array<string, mixed> $mapper
     * @return list<int>
     */
    private function insertLookup(int $tenantId, string $table, array $rows, callable $mapper): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $data = $mapper($row);
            $columns = array_keys($data);
            $placeholders = implode(', ', array_map(static fn (string $c): string => ":{$c}", $columns));
            $columnList = implode(', ', $columns);

            $statement = $this->pdo->prepare(
                "INSERT INTO {$table} (tenant_id, {$columnList}) VALUES (:tenant_id, {$placeholders})"
            );
            $statement->execute(['tenant_id' => $tenantId] + $data);
            $ids[] = (int) $this->pdo->lastInsertId();
        }

        return $ids;
    }

    /**
     * @return array<string, int> acronym => id
     */
    private function insertCompanySizes(int $tenantId): array
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO company_sizes (tenant_id, acronym, name, display_order)
             VALUES (:tenant_id, :acronym, :name, :display_order)'
        );

        $byAcronym = [];
        foreach (self::COMPANY_SIZES as $size) {
            $statement->execute(['tenant_id' => $tenantId] + $size);
            $byAcronym[$size['acronym']] = (int) $this->pdo->lastInsertId();
        }

        return $byAcronym;
    }

    /**
     * @return array{0: int, 1: int, 2: int} [bankId, branchId, bankAccountId]
     */
    private function insertBanking(int $tenantId): array
    {
        $bank = $this->pdo->prepare(
            'INSERT INTO banks (tenant_id, code_febraban, name, logo_path)
             VALUES (:tenant_id, :code, :name, :logo)'
        );
        $bank->execute([
            'tenant_id' => $tenantId,
            'code' => '756',
            'name' => 'Banco Cooperativo Sicoob S.A.',
            'logo' => '/assets/img/banks/sicoob.svg',
        ]);
        $bankId = (int) $this->pdo->lastInsertId();

        $branch = $this->pdo->prepare(
            'INSERT INTO bank_branches (tenant_id, bank_id, code, digit, name)
             VALUES (:tenant_id, :bank_id, :code, :digit, :name)'
        );
        $branch->execute([
            'tenant_id' => $tenantId,
            'bank_id' => $bankId,
            'code' => '4001',
            'digit' => '0',
            'name' => 'Agência Demo Vale Dourado',
        ]);
        $branchId = (int) $this->pdo->lastInsertId();

        // Deliberadamente sem inserir credenciais de API para esta conta — ver
        // docs/features/2026-08-17_marketing-demo-seeder.md: sem credenciais,
        // ProviderFactory::for() nunca faz uma chamada de rede real (cai no
        // fallback CNAB do Sicoob ou lança exceção síncrona antes de qualquer I/O).
        $account = $this->pdo->prepare(
            'INSERT INTO bank_accounts (tenant_id, branch_id, number, digit, account_type, agreement_code, purpose)
             VALUES (:tenant_id, :branch_id, :number, :digit, :type, :agreement, :purpose)'
        );
        $account->execute([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'number' => '90012',
            'digit' => '3',
            'type' => 'checking',
            'agreement' => 'DEMO-90012',
            'purpose' => 'Arrecadação Sindical (demo)',
        ]);
        $bankAccountId = (int) $this->pdo->lastInsertId();

        return [$bankId, $branchId, $bankAccountId];
    }

    /**
     * @return list<int>
     */
    private function insertContributionTypes(int $tenantId, int $bankAccountId): array
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO contribution_types
                (tenant_id, bank_account_id, description, periodicity, is_required_for_certificate, category, status)
             VALUES (:tenant_id, :bank_account_id, :description, :periodicity, :required, :category, 1)'
        );

        $ids = [];
        foreach (self::CONTRIBUTION_TYPES as $type) {
            $statement->execute([
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'description' => $type['description'],
                'periodicity' => $type['periodicity'],
                'required' => $type['required_cert'],
                'category' => $type['category'],
            ]);
            $ids[] = (int) $this->pdo->lastInsertId();
        }

        return $ids;
    }

    /**
     * @return array<int, array<int, array<int, int>>> typeIndex => [year => [monthKey => rate_id]]
     *         monthKey é 0 para os tipos anuais (1 rate/ano) e 1..12 para o
     *         tipo mensal (uma "versão" de rate por mês — necessário porque
     *         uq_boletos_generation_guard exige contribution_rate_id distinto
     *         por boleto do mesmo (empresa, tipo, ano)).
     */
    private function insertContributionRates(int $tenantId): array
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO contribution_rates
                (tenant_id, contribution_type_id, exercise_year, range_start, range_end, aliquot, add_amount, min_amount, max_amount, version, status)
             VALUES (:tenant_id, :type_id, :year, :range_start, :range_end, :aliquot, 0.00, :min_amount, :max_amount, :version, 1)'
        );

        $rates = [];
        foreach (self::CONTRIBUTION_TYPES as $typeIndex => $type) {
            $typeId = $this->ids['contribution_types'][$typeIndex];
            $rates[$typeIndex] = [];
            $isMonthly = $typeIndex === self::MONTHLY_TYPE_INDEX;
            $monthKeys = $isMonthly ? range(1, 12) : [0];

            foreach (self::EXERCISE_YEARS as $year) {
                $rates[$typeIndex][$year] = [];

                foreach ($monthKeys as $monthKey) {
                    // Faixa deliberadamente limitada só no tipo 0 / exercício corrente,
                    // para que a empresa "no_rate" (capital_social=750000) fique de fora.
                    $isCapped = $typeIndex === 0 && $year === self::CURRENT_EXERCISE_YEAR;

                    $statement->execute([
                        'tenant_id' => $tenantId,
                        'type_id' => $typeId,
                        'year' => $year,
                        'range_start' => '0.00',
                        'range_end' => $isCapped ? '500000.00' : null,
                        'aliquot' => $isMonthly ? '0.001000' : '0.008000',
                        'min_amount' => $isMonthly ? '30.00' : '150.00',
                        'max_amount' => $isMonthly ? '300.00' : '3000.00',
                        'version' => max(1, $monthKey),
                    ]);

                    $rates[$typeIndex][$year][$monthKey] = (int) $this->pdo->lastInsertId();
                }
            }
        }

        return $rates;
    }

    /**
     * @return list<int>
     */
    private function insertAccountants(int $tenantId): array
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO accountants
                (tenant_id, document, document_type, name, trade_name, crc, crc_number, crc_status, responsible_name, email, phone, status)
             VALUES (:tenant_id, :document, :document_type, :name, :trade_name, :crc, :crc_number, "active", :responsible_name, :email, :phone, 1)'
        );

        $contact = $this->pdo->prepare(
            'INSERT INTO accountant_contacts (tenant_id, accountant_id, name, email, phone, role, is_primary, status)
             VALUES (:tenant_id, :accountant_id, :name, :email, :phone, "Principal", 1, 1)'
        );

        $ids = [];
        foreach (self::ACCOUNTANTS as $accountant) {
            $isCpf = $accountant['doc_type'] === 'cpf';
            $document = $isCpf
                ? $this->generatePlausibleCpf(500 + count($ids))
                : $this->generateValidCnpj($accountant['cnpj_seed']);
            $responsibleName = $isCpf ? 'Fulano de Tal' : 'Responsável Técnico ' . $accountant['trade'];

            $statement->execute([
                'tenant_id' => $tenantId,
                'document' => $document,
                'document_type' => $accountant['doc_type'],
                'name' => $accountant['name'],
                'trade_name' => $accountant['trade'],
                'crc' => $accountant['crc'],
                'crc_number' => $accountant['crc'],
                'responsible_name' => $responsibleName,
                'email' => $accountant['email'],
                'phone' => $accountant['phone'],
            ]);
            $accountantId = (int) $this->pdo->lastInsertId();
            $ids[] = $accountantId;

            $contact->execute([
                'tenant_id' => $tenantId,
                'accountant_id' => $accountantId,
                'name' => $responsibleName,
                'email' => $accountant['email'],
                'phone' => $accountant['phone'],
            ]);
        }

        return $ids;
    }

    /**
     * @param list<array<string, mixed>> $companiesPlan
     * @return list<int> índice do plano => company_id real
     */
    private function insertCompanies(int $tenantId, array $companiesPlan): array
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO companies
                (tenant_id, cnpj, razao_social, nome_fantasia, email_1, zip_code, address, number, district,
                 id_contador, status_repis, city_id, regime_id, company_size_id, main_activity_id, capital_social,
                 certificate_blocked, status, registered_at, cancelled_at, direct_mail_enabled)
             VALUES
                (:tenant_id, :cnpj, :razao_social, :nome_fantasia, :email_1, :zip_code, :address, :number, :district,
                 :id_contador, :status_repis, :city_id, :regime_id, :company_size_id, :main_activity_id, :capital_social,
                 :certificate_blocked, 1, :registered_at, :cancelled_at, :direct_mail_enabled)'
        );

        $cityIds = $this->ids['cities'];
        $regimeIds = $this->ids['regimes'];
        $activityIds = $this->ids['activities'];
        $sizeByAcronym = $this->ids['company_sizes_by_acronym'];
        $accountantIds = $this->ids['accountants'];

        $companyIds = [];
        foreach ($companiesPlan as $company) {
            $i = $company['index'];
            $hasEmail = $company['has_email'];
            $hasAddress = $company['has_full_address'];
            $cityId = $company['city_index'] !== null ? $cityIds[$company['city_index']] : null;

            $statement->execute([
                'tenant_id' => $tenantId,
                'cnpj' => $company['cnpj'],
                'razao_social' => $company['razao_social'],
                'nome_fantasia' => $company['nome_fantasia'],
                'email_1' => $hasEmail ? $this->companySlugEmail($company['nome_fantasia']) : null,
                'zip_code' => $hasAddress ? sprintf('14%03d-%03d', $i, ($i * 7) % 900) : null,
                'address' => $hasAddress ? 'Rua das Empresas, ' . (100 + $i) : null,
                'number' => $hasAddress ? (string) (100 + $i) : null,
                'district' => $hasAddress ? 'Centro' : null,
                'id_contador' => $accountantIds[$company['accountant_index']],
                'status_repis' => $company['status_repis_legacy'],
                'city_id' => $cityId,
                'regime_id' => $company['regime_index'] !== null ? $regimeIds[$company['regime_index']] : null,
                'company_size_id' => $company['size_acronym'] !== null ? $sizeByAcronym[$company['size_acronym']] : null,
                'main_activity_id' => $company['activity_index'] !== null ? $activityIds[$company['activity_index']] : null,
                'capital_social' => $company['capital_social'],
                'certificate_blocked' => $company['certificate_blocked'],
                'registered_at' => sprintf('%04d-%02d-15', $company['registered_year'], $company['registered_month']),
                'cancelled_at' => $company['cancelled']
                    ? sprintf('2025-%02d-20', 1 + (($company['index'] * 3) % 12))
                    : null,
                'direct_mail_enabled' => $company['direct_mail_enabled'],
            ]);

            $companyIds[$i] = (int) $this->pdo->lastInsertId();
        }

        return $companyIds;
    }

    /**
     * @param list<array{company_index: int, type_index: int}> $links
     */
    private function insertCompanyContributionTypes(int $tenantId, array $links): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO company_contribution_types (company_id, contribution_type_id, tenant_id, status)
             VALUES (:company_id, :type_id, :tenant_id, 1)'
        );

        foreach ($links as $link) {
            $statement->execute([
                'company_id' => $this->ids['companies'][$link['company_index']],
                'type_id' => $this->ids['contribution_types'][$link['type_index']],
                'tenant_id' => $tenantId,
            ]);
        }
    }

    /**
     * @param list<array<string, mixed>> $boletosPlan
     */
    private function insertBoletos(int $tenantId, int $bankAccountId, array $boletosPlan): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO boletos
                (tenant_id, company_id, contribution_type_id, contribution_rate_id, bank_account_id, exercise_year,
                 protocol, nosso_numero, bank_registration_method, due_date, amount_original, amount_paid, paid_at,
                 payment_source, status)
             VALUES
                (:tenant_id, :company_id, :type_id, :rate_id, :bank_account_id, :year,
                 :protocol, :nosso_numero, :method, :due_date, :amount, :amount_paid, :paid_at,
                 :payment_source, :status)'
        );

        $apiLogStatement = $this->pdo->prepare(
            'INSERT INTO bank_api_logs
                (tenant_id, bank_account_id, provider, operation, boleto_id, success, error_message, http_status)
             VALUES (:tenant_id, :bank_account_id, "sicoob_api", "register_boleto", :boleto_id, 0, :error_message, 502)'
        );

        $rates = $this->ids['contribution_rates'];
        $companyIds = $this->ids['companies'];

        foreach ($boletosPlan as $boleto) {
            $companyId = $companyIds[$boleto['company_index']];
            $typeId = $this->ids['contribution_types'][$boleto['type_index']];
            $rateId = $rates[$boleto['type_index']][$boleto['year']][$boleto['month_key']];

            $amountPaid = null;
            if ($boleto['status'] === 'paid') {
                $amountPaid = $boleto['amount'];
            } elseif ($boleto['status'] === 'partial') {
                $amountPaid = round($boleto['amount'] * 0.4, 2);
            }

            $protocol = sprintf('DEMO-%d-%d-%d-%02d', $companyId, $typeId, $boleto['year'], $boleto['month_key']);
            if ($boleto['is_api_error_demo']) {
                $protocol .= '-ERR';
            }

            $statement->execute([
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'type_id' => $typeId,
                'rate_id' => $rateId,
                'bank_account_id' => $bankAccountId,
                'year' => $boleto['year'],
                'protocol' => $protocol,
                'nosso_numero' => $boleto['nosso_numero'],
                'method' => $boleto['bank_registration_method'],
                'due_date' => $boleto['due_date'],
                'amount' => $boleto['amount'],
                'amount_paid' => $amountPaid,
                'paid_at' => $boleto['paid_at'],
                'payment_source' => $amountPaid !== null ? 'manual' : null,
                'status' => $boleto['status'],
            ]);

            if ($boleto['is_api_error_demo']) {
                $boletoId = (int) $this->pdo->lastInsertId();
                $apiLogStatement->execute([
                    'tenant_id' => $tenantId,
                    'bank_account_id' => $bankAccountId,
                    'boleto_id' => $boletoId,
                    'error_message' => 'Timeout ao registrar boleto na API do banco (simulado para demonstração — nenhuma chamada real foi feita).',
                ]);
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $companiesPlan
     * @param list<array<string, mixed>> $boletosPlan
     * @param list<array{company_index: int, type_index: int}> $links
     */
    private function insertRepis(int $tenantId, array $companiesPlan, array $boletosPlan, array $links): void
    {
        $sizeByAcronym = $this->ids['company_sizes_by_acronym'];

        $sizesStatement = $this->pdo->prepare(
            'INSERT INTO repis_allowed_company_sizes (tenant_id, company_size_id) VALUES (:tenant_id, :size_id)'
        );
        foreach (self::REPIS_ALLOWED_SIZES as $acronym) {
            $sizesStatement->execute(['tenant_id' => $tenantId, 'size_id' => $sizeByAcronym[$acronym]]);
        }

        $settingsStatement = $this->pdo->prepare(
            'INSERT INTO repis_settings (tenant_id, default_exercise_year) VALUES (:tenant_id, :year)'
        );
        $settingsStatement->execute(['tenant_id' => $tenantId, 'year' => self::REPIS_TARGET_EXERCISE_YEAR]);

        $eligibility = $this->computeRepisEligibility($companiesPlan, $boletosPlan, $links);

        $authStatement = $this->pdo->prepare(
            'INSERT INTO repis_authorizations
                (tenant_id, company_id, exercise_year, status, authorization_hash, checked_values, pending_items, manual_override)
             VALUES (:tenant_id, :company_id, :year, :status, :hash, :checked, :pending, 0)'
        );

        foreach ($companiesPlan as $company) {
            $i = $company['index'];
            $isEligible = $eligibility[$i] ?? false;
            $companyId = $this->ids['companies'][$i];

            $pendingItems = [];
            if (!$isEligible) {
                if ($company['is_incomplete']) {
                    $pendingItems[] = ['code' => 'cadastro_incompleto', 'label' => 'Cadastro com campos obrigatórios ausentes'];
                }
                if ($company['size_acronym'] !== null && !in_array($company['size_acronym'], self::REPIS_ALLOWED_SIZES, true)) {
                    $pendingItems[] = ['code' => 'porte_nao_elegivel', 'label' => 'Porte não elegível para REPIS neste tenant'];
                }
                if ($pendingItems === []) {
                    $pendingItems[] = ['code' => 'contribuicao_obrigatoria_pendente', 'label' => 'Contribuição obrigatória do exercício ainda não paga'];
                }
            }

            $authStatement->execute([
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'year' => self::REPIS_TARGET_EXERCISE_YEAR,
                'status' => $isEligible ? 'eligible' : 'ineligible',
                'hash' => hash('sha256', "demo:{$tenantId}:{$companyId}:" . self::REPIS_TARGET_EXERCISE_YEAR),
                'checked' => json_encode(['capital_social' => $company['capital_social'], 'porte' => $company['size_acronym']], JSON_UNESCAPED_UNICODE),
                'pending' => $pendingItems === [] ? null : json_encode($pendingItems, JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    private function insertMailingTemplates(int $tenantId): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO mailing_email_templates (tenant_id, name, subject, body_html, body_text, is_default, status)
             VALUES (:tenant_id, :name, :subject, :body_html, :body_text, :is_default, 1)'
        );

        $templates = [
            [
                'name' => 'Aviso de Vencimento de Contribuição',
                'subject' => 'Aviso: contribuição sindical com vencimento próximo',
                'body_html' => '<p>Prezado(a) associado(a),</p>'
                    . '<p>Informamos que a sua contribuição sindical deste exercício está com vencimento próximo. '
                    . 'Para evitar encargos, regularize o pagamento dentro do prazo.</p>'
                    . '<p>Em caso de dúvidas, entre em contato com nossa central de atendimento.</p>'
                    . '<p>Atenciosamente,<br>Sindicato do Comércio Varejista de Vale Dourado</p>',
                'body_text' => "Prezado(a) associado(a), sua contribuição sindical está com vencimento próximo. "
                    . 'Regularize o pagamento dentro do prazo para evitar encargos.',
                'is_default' => 1,
            ],
            [
                'name' => 'Campanha de Regularização Cadastral',
                'subject' => 'Atualize seus dados cadastrais',
                'body_html' => '<p>Prezado(a) associado(a),</p>'
                    . '<p>Estamos atualizando a base de contribuintes e identificamos que alguns dos seus dados '
                    . 'cadastrais podem estar desatualizados.</p>'
                    . '<p>Pedimos gentilmente que confirme ou atualize suas informações junto à secretaria do sindicato.</p>'
                    . '<p>Atenciosamente,<br>Sindicato do Comércio Varejista de Vale Dourado</p>',
                'body_text' => 'Prezado(a) associado(a), pedimos que confirme ou atualize seus dados cadastrais junto à secretaria do sindicato.',
                'is_default' => 0,
            ],
        ];

        foreach ($templates as $template) {
            $statement->execute(['tenant_id' => $tenantId] + $template);
        }
    }

    // ------------------------------------------------------------------
    // Reset (--reset)
    // ------------------------------------------------------------------

    private function resetTenantData(int $tenantId): void
    {
        $this->assertTenantIsSafe($tenantId, self::TENANT_SUBDOMINIO);

        Logger::write('MarketingDemoSeeder reset started', 'INFO', ['tenant_id' => $tenantId]);

        // Ordem inversa de dependência de FK. Cada DELETE é escopado por
        // tenant_id (ou, quando a tabela não tem a coluna, por join em uma
        // tabela que tem) — nunca um DELETE sem filtro de tenant.
        $statements = [
            'DELETE FROM bank_api_logs WHERE tenant_id = :tenant_id',
            'DELETE FROM repis_authorizations WHERE tenant_id = :tenant_id',
            'DELETE FROM repis_allowed_company_sizes WHERE tenant_id = :tenant_id',
            'DELETE FROM repis_settings WHERE tenant_id = :tenant_id',
            'DELETE FROM mailing_email_templates WHERE tenant_id = :tenant_id',
            'DELETE FROM boletos WHERE tenant_id = :tenant_id',
            'DELETE FROM company_contribution_types WHERE tenant_id = :tenant_id',
            'DELETE FROM companies WHERE tenant_id = :tenant_id',
            'DELETE FROM contribution_rates WHERE tenant_id = :tenant_id',
            'DELETE FROM contribution_types WHERE tenant_id = :tenant_id',
            'DELETE FROM accountant_contacts WHERE tenant_id = :tenant_id',
            'DELETE FROM accountants WHERE tenant_id = :tenant_id',
            'DELETE FROM bank_accounts WHERE tenant_id = :tenant_id',
            'DELETE FROM bank_branches WHERE tenant_id = :tenant_id',
            'DELETE FROM banks WHERE tenant_id = :tenant_id',
            'DELETE FROM company_sizes WHERE tenant_id = :tenant_id',
            'DELETE FROM regimes WHERE tenant_id = :tenant_id',
            'DELETE FROM activities WHERE tenant_id = :tenant_id',
            'DELETE FROM cities WHERE tenant_id = :tenant_id',
            'DELETE FROM tenant_limits WHERE tenant_id = :tenant_id',
            'DELETE FROM users WHERE tenant_id = :tenant_id',
            'DELETE FROM tenants WHERE id = :tenant_id',
        ];

        $this->pdo->beginTransaction();
        try {
            foreach ($statements as $sql) {
                $this->pdo->prepare($sql)->execute(['tenant_id' => $tenantId]);
            }
            $this->pdo->commit();
            Logger::write('MarketingDemoSeeder reset completed', 'INFO', ['tenant_id' => $tenantId]);
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            Logger::write('MarketingDemoSeeder reset failed', 'ERROR', ['error' => $exception->getMessage()]);
            throw $exception;
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function companySlugEmail(string $fantasia): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '', $this->stripAccents($fantasia)) ?? ''));
        return "contato@{$slug}.test";
    }

    private function stripAccents(string $text): string
    {
        $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        return $transliterated !== false ? $transliterated : $text;
    }

    /**
     * CNPJ numérico com dígitos verificadores válidos (mesmo algoritmo de
     * app/Support/Cnpj.php::validate() — mod-11, pesos padrão). Raiz
     * começa em 99, faixa não alocada pela Receita Federal para CNPJs
     * reais, para reduzir ao mínimo qualquer coincidência com uma empresa
     * de verdade.
     */
    private function generateValidCnpj(int $seed): string
    {
        $base = str_pad((string) (99000000 + ($seed % 900000)), 8, '0', STR_PAD_LEFT) . '0001';
        $digits = array_map('intval', str_split($base));

        $d1 = $this->cnpjCheckDigit($digits, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        $digits[] = $d1;
        $d2 = $this->cnpjCheckDigit($digits, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        $digits[] = $d2;

        return implode('', $digits);
    }

    /**
     * @param list<int> $values
     * @param list<int> $weights
     */
    private function cnpjCheckDigit(array $values, array $weights): int
    {
        $sum = 0;
        foreach ($weights as $i => $w) {
            $sum += $values[$i] * $w;
        }
        $r = $sum % 11;
        return $r < 2 ? 0 : 11 - $r;
    }

    /**
     * CPF de 11 dígitos plausível para um titular obviamente fictício
     * ("Fulano de Tal"). A validação do app (EscritorioController::isValidDocument)
     * só exige 11 dígitos não-todos-iguais — sem checksum real — então não
     * há necessidade de mod-11 aqui.
     */
    private function generatePlausibleCpf(int $seed): string
    {
        $n = 90000000000 + ($seed % 900000000);
        return str_pad((string) $n, 11, '0', STR_PAD_LEFT);
    }

    private function generateStrongPassword(): string
    {
        $lower = 'abcdefghijkmnpqrstuvwxyz';
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        $symbols = '!@#$%&*+-';

        $chars = [
            $lower[random_int(0, strlen($lower) - 1)],
            $upper[random_int(0, strlen($upper) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];

        $all = $lower . $upper . $digits . $symbols;
        for ($i = 0; $i < 16; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        shuffle($chars);
        return implode('', $chars);
    }

    private function uuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $options = getopt('', ['confirm', 'reset']);
    $seeder = new MarketingDemoSeeder();
    $seeder->run(isset($options['confirm']), isset($options['reset']));
}
