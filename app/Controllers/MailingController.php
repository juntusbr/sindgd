<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Router;
use App\Repositories\MailingCampaignRepository;
use App\Repositories\MailingEmailTemplateRepository;
use App\Repositories\MailingLabelTemplateRepository;
use App\Repositories\MailingRecipientRepository;
use App\Repositories\TenantSmtpRepository;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Services\MailingCampaignService;
use App\Services\MailingEmailQueueService;
use App\Services\MailingLabelHtmlRenderer;
use App\Services\MailingBoletoScopeService;
use App\Services\MailingOptOutPageRenderer;
use App\Services\MailingOptOutService;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class MailingController extends Controller
{
    private const LIMIT_LIST = 500;
    private const LIMIT_EXPORT = 10000;

    public function index(): void
    {
        $user = $this->requireAccess();

        if ($user === null) {
            return;
        }

        $this->render('pages/mala_direta.php', [
            'title' => 'Etiquetas',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function mailingIndex(): void
    {
        $user = $this->requireEmailAccess();

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $smtp = $this->smtpSettings($tenantId);
        $mailingConfig = (new MailingCampaignService())->mailingSettings($tenantId);

        $this->render('pages/malling.php', [
            'title' => 'Malling',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
            'smtpInfo' => [
                'enabled' => (int) ($smtp['enabled'] ?? 0),
                'allow_mailing' => (int) ($smtp['allow_mailing'] ?? 0),
                'from_name' => (string) ($smtp['from_name'] ?? ''),
                'from_email' => (string) ($smtp['from_email'] ?? ''),
                'host' => (string) ($smtp['smtp_host'] ?? ''),
                'port' => (int) ($smtp['smtp_port'] ?? 587),
            ],
            'mailingConfig' => $mailingConfig,
        ]);
    }

    #[OA\Get(
        path: '/api/mailing/form-data',
        operationId: 'mailingFormData',
        summary: 'Dados para formulario de mala direta (cidades, portes, modelos)',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Dados do formulario retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function formData(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $recipients = new MailingRecipientRepository();

            $this->respond(true, [
                'cities' => $recipients->cityOptions($tenantId),
                'accountant_cities' => $recipients->accountantCityOptions($tenantId),
                'activities' => $recipients->activityOptions($tenantId),
                'regimes' => $recipients->options('regimes', 'name', $tenantId),
                'company_sizes' => $recipients->sizeOptions($tenantId),
                'accountants' => $recipients->options('accountants', 'name', $tenantId),
                'companies' => $recipients->companyOptions($tenantId),
                'years' => $recipients->years($tenantId),
                'contribution_types' => $recipients->options('contribution_types', 'description', $tenantId),
                'label_templates' => (new MailingLabelTemplateRepository())->list($tenantId),
                'can_export' => $this->hasPermission(Permissions::TENANT_MAILING_EXPORT, $user),
            ], 'Filtros de mala direta carregados.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar filtros de mala direta', $exception);
            $this->respond(false, [], 'Não foi possível carregar os filtros.', 500);
        }
    }

    #[OA\Get(
        path: '/api/mailing/recipients',
        operationId: 'mailingRecipients',
        summary: 'Lista destinatarios de mala direta com filtros',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'activity_id',          in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'regime_id',            in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_size_id',      in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'direct_mail_enabled',  in: 'query', required: false, schema: new OA\Schema(type: 'integer', enum: [0, 1])),
            new OA\Parameter(name: 'page',                 in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Destinatarios retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function recipients(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->resolveRecipientFilters($tenantId, $this->filters());
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $perPage = max(10, min(self::LIMIT_LIST, (int) ($_GET['per_page'] ?? 50)));
            $destination = in_array($_GET['destination'] ?? '', ['contribuinte', 'escritorio'], true)
                ? (string) $_GET['destination'] : 'contribuinte';

            $repository = new MailingRecipientRepository();

            if ($destination === 'escritorio') {
                $dbFilters = $filters;
                $dbFilters['email_only'] = 0; // email_only filtered post-dedup on accountant_email
                $allRows = $repository->recipientRows($tenantId, $dbFilters, self::LIMIT_EXPORT);
                $deduped = $this->deduplicateByAccountant($allRows);
                if ((int) ($filters['email_only'] ?? 0) === 1) {
                    $deduped = array_values(array_filter(
                        $deduped,
                        static fn (array $r): bool => trim((string) ($r['accountant_email'] ?? '')) !== ''
                    ));
                }
                $total = count($deduped);
                $pageRows = array_slice($deduped, ($page - 1) * $perPage, $perPage);
                $cards = $this->cardsForDestination($deduped, 'escritorio');
            } else {
                $pageRows = $repository->recipientRows($tenantId, $filters, $perPage, ($page - 1) * $perPage);
                $counts = $repository->recipientCounts($tenantId, $filters);
                $cards = $counts;
                $total = $counts['eligible'];
            }

            Router::json([
                'success' => true,
                'data' => [
                    'cards' => $cards,
                    'rows' => $this->recipientRowsForView($pageRows, $user),
                ],
                'meta' => [
                    'pagination' => [
                        'page' => $page,
                        'per_page' => $perPage,
                        'total' => $total,
                        'total_pages' => max(1, (int) ceil($total / $perPage)),
                    ],
                ],
                'message' => 'Destinatários carregados.',
            ]);
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar destinatários de mala direta', $exception);
            $this->respond(false, [], 'Não foi possível carregar os destinatários.', 500);
        }
    }

    #[OA\Get(
        path: '/api/mailing/export',
        operationId: 'mailingExport',
        summary: 'Exportar lista de destinatarios em CSV',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'activity_id',          in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'regime_id',            in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_size_id',      in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'direct_mail_enabled',  in: 'query', required: false, schema: new OA\Schema(type: 'integer', enum: [0, 1])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo CSV de destinatarios.',
                content: new OA\MediaType(mediaType: 'text/csv')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function export(): void
    {
        $user = $this->requireExportAccess(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $filters = $this->resolveRecipientFilters($tenantId, $this->filters());
        $destination = in_array($_GET['destination'] ?? '', ['contribuinte', 'escritorio'], true)
            ? (string) $_GET['destination'] : 'contribuinte';

        try {
            $rows = (new MailingRecipientRepository())->recipientRows($tenantId, $filters, self::LIMIT_EXPORT);

            if ($destination === 'escritorio') {
                $rows = $this->deduplicateByAccountant($rows);
            }

            $cards = $this->cardsForDestination($rows, $destination);

            $this->auditLog('MAILING_EXPORT', 'mailing', null, [], [
                'filters' => $filters,
                'destination' => $destination,
                'row_count' => count($rows),
                'incomplete_address' => $cards['address_incomplete'],
            ], $tenantId);
            Logger::write('Exportação de mala direta solicitada', 'INFO', [
                'tenant_id' => $tenantId,
                'filters' => $filters,
                'destination' => $destination,
                'row_count' => count($rows),
                'incomplete_address' => $cards['address_incomplete'],
            ]);

            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            if ($destination === 'escritorio') {
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="escritorios_' . date('Ymd_His') . '.csv"');
                fputcsv($output, ['Escritório', 'CNPJ', 'Logradouro', 'Número', 'Complemento', 'Bairro', 'Cidade', 'UF', 'CEP'], ';');
                foreach ($rows as $row) {
                    fputcsv($output, [
                        $row['accountant_name'],
                        $row['accountant_document'],
                        $row['accountant_address'],
                        $row['accountant_number'],
                        $row['accountant_complement'],
                        $row['accountant_district'],
                        $row['accountant_city'],
                        $row['accountant_uf'],
                        $row['accountant_zip_code'],
                    ], ';');
                }
            } else {
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="mala_direta_' . date('Ymd_His') . '.csv"');
                fputcsv($output, [
                    'Razão Social', 'CNPJ', 'Logradouro', 'Número', 'Complemento',
                    'Bairro', 'Cidade', 'UF', 'CEP', 'Telefone', 'Email Principal', 'Endereço Completo',
                ], ';');
                foreach ($rows as $row) {
                    fputcsv($output, [
                        $row['razao_social'],
                        $row['cnpj'],
                        $row['address'],
                        $row['number'],
                        $row['complement'],
                        $row['district'],
                        $row['city_name'],
                        $row['city_uf'],
                        $row['zip_code'],
                        $row['phone'],
                        $row['email_1'],
                        $row['address_complete'] ? 'Sim' : 'Não',
                    ], ';');
                }
            }
        } catch (Throwable $exception) {
            $this->logError('Erro ao exportar mala direta', $exception);
            $this->respond(false, [], 'Não foi possível exportar a mala direta.', 500);
        }
    }

    public function labels(): void
    {
        $user = $this->requireExportAccess();

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $filters = $this->resolveRecipientFilters($tenantId, $this->filters());
        $destination = in_array($_GET['destination'] ?? '', ['contribuinte', 'escritorio'], true)
            ? (string) $_GET['destination'] : 'contribuinte';

        try {
            $rows = (new MailingRecipientRepository())->recipientRows($tenantId, $filters, self::LIMIT_EXPORT);
            $rows = $this->sortLabelRows($rows, $destination);
            if ($destination === 'escritorio') {
                $rows = $this->deduplicateByAccountant($rows);
            }

            $cards = $this->cardsForDestination($rows, $destination);
            $template = (new MailingLabelTemplateRepository())->forPrint($tenantId, $this->intQuery('template_id'));

            $printOptions = $this->labelPrintOffset();
            $this->auditLog('MAILING_LABELS_PRINT', 'mailing', null, [], [
                'filters' => $filters,
                'destination' => $destination,
                'template_id' => (int) ($template['id'] ?? 0),
                'row_count' => count($rows),
                'incomplete_address' => $cards['address_incomplete'],
                'start_row' => $printOptions['start_row'],
                'start_col' => $printOptions['start_col'],
            ], $tenantId);
            Logger::write('Impressão de etiquetas de mala direta solicitada', 'INFO', [
                'tenant_id' => $tenantId,
                'filters' => $filters,
                'destination' => $destination,
                'template_id' => (int) ($template['id'] ?? 0),
                'row_count' => count($rows),
                'incomplete_address' => $cards['address_incomplete'],
            ]);

            header('Content-Type: text/html; charset=utf-8');
            echo (new MailingLabelHtmlRenderer())->render(
                $rows,
                $cards,
                $template,
                $this->senderProfile($tenantId, $user),
                $this->contributionInfoLine(),
                $destination,
                $printOptions
            );
        } catch (Throwable $exception) {
            $this->logError('Erro ao gerar etiquetas de mala direta', $exception);
            http_response_code(500);
            echo 'Não foi possível gerar etiquetas.';
        }
    }

    #[OA\Get(
        path: '/api/mailing/templates',
        operationId: 'mailingTemplates',
        summary: 'Lista modelos de etiqueta de mala direta',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Modelos retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function templates(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $this->respond(true, [
                'templates' => (new MailingLabelTemplateRepository())->list($this->tenantId($user), false),
                'can_manage' => $this->hasPermission(Permissions::TENANT_MAILING_EXPORT, $user),
            ], 'Modelos de etiqueta carregados.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar modelos de etiqueta', $exception);
            $this->respond(false, [], 'Não foi possível carregar os modelos.', 500);
        }
    }

    #[OA\Post(
        path: '/api/mailing/templates',
        operationId: 'mailingTemplateStore',
        summary: 'Criar modelo de etiqueta de mala direta',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'template_type'],
                properties: [
                    new OA\Property(property: 'name',                   type: 'string'),
                    new OA\Property(property: 'template_type',          type: 'string', enum: ['label', 'envelope']),
                    new OA\Property(property: 'paper_size',             type: 'string', example: 'A4'),
                    new OA\Property(property: 'orientation',            type: 'string', enum: ['portrait', 'landscape']),
                    new OA\Property(property: 'columns_count',          type: 'integer'),
                    new OA\Property(property: 'rows_count',             type: 'integer'),
                    new OA\Property(property: 'margin_top_mm',          type: 'number', format: 'float'),
                    new OA\Property(property: 'margin_right_mm',        type: 'number', format: 'float'),
                    new OA\Property(property: 'margin_bottom_mm',       type: 'number', format: 'float'),
                    new OA\Property(property: 'margin_left_mm',         type: 'number', format: 'float'),
                    new OA\Property(property: 'label_width_mm',         type: 'number', format: 'float'),
                    new OA\Property(property: 'label_height_mm',        type: 'number', format: 'float'),
                    new OA\Property(property: 'gap_x_mm',               type: 'number', format: 'float'),
                    new OA\Property(property: 'gap_y_mm',               type: 'number', format: 'float'),
                    new OA\Property(property: 'font_size_pt',           type: 'number', format: 'float'),
                    new OA\Property(property: 'show_sender',            type: 'integer', enum: [0, 1]),
                    new OA\Property(property: 'show_document',          type: 'integer', enum: [0, 1]),
                    new OA\Property(property: 'show_contact',           type: 'integer', enum: [0, 1]),
                    new OA\Property(property: 'show_contribution_info', type: 'integer', enum: [0, 1]),
                    new OA\Property(property: 'uppercase_name',         type: 'integer', enum: [0, 1]),
                    new OA\Property(property: 'extra_text',             type: 'string', nullable: true),
                    new OA\Property(property: 'is_default',             type: 'integer', enum: [0, 1]),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Modelo criado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function templateStore(): void
    {
        $user = $this->requireExportAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $data = $this->normalizeTemplatePayload($this->jsonPayload());
            $templates = new MailingLabelTemplateRepository();
            $id = $templates->create($tenantId, $data);

            $this->auditLog('MAILING_LABEL_TEMPLATE_CREATE', 'mailing_label_templates', $id, [], $data, $tenantId);
            $this->respond(true, [
                'id' => $id,
                'template' => $templates->fetch($tenantId, $id),
                'label_templates' => $templates->list($tenantId, false),
            ], 'Modelo de etiqueta criado.', 201);
        } catch (Throwable $exception) {
            $this->logError('Erro ao criar modelo de etiqueta', $exception);
            $this->respond(false, [], 'Não foi possível criar o modelo de etiqueta.', 500);
        }
    }

    #[OA\Put(
        path: '/api/mailing/templates',
        operationId: 'mailingTemplateUpdate',
        summary: 'Atualizar modelo de etiqueta de mala direta',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Modelo atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Modelo nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function templateUpdate(array $params = []): void
    {
        $user = $this->requireExportAccess(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId($params);
        $templates = new MailingLabelTemplateRepository();
        $old = $templates->fetch($tenantId, $id);
        if ($old === null) {
            $this->respond(false, [], 'Modelo de etiqueta não encontrado.', 404);
            return;
        }

        try {
            $data = $this->normalizeTemplatePayload($this->jsonPayload());
            $templates->update($tenantId, $id, $data);

            $this->auditLog('MAILING_LABEL_TEMPLATE_UPDATE', 'mailing_label_templates', $id, $old, $data, $tenantId);
            $this->respond(true, [
                'template' => $templates->fetch($tenantId, $id),
                'label_templates' => $templates->list($tenantId, false),
            ], 'Modelo de etiqueta atualizado.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao atualizar modelo de etiqueta', $exception);
            $this->respond(false, [], 'Não foi possível atualizar o modelo de etiqueta.', 500);
        }
    }

    #[OA\Delete(
        path: '/api/mailing/templates',
        operationId: 'mailingTemplateDelete',
        summary: 'Inativar modelo de etiqueta de mala direta',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Modelo inativado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Modelo nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function templateDelete(array $params = []): void
    {
        $user = $this->requireExportAccess(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId($params);
        $templates = new MailingLabelTemplateRepository();
        $old = $templates->fetch($tenantId, $id);
        if ($old === null) {
            $this->respond(false, [], 'Modelo de etiqueta não encontrado.', 404);
            return;
        }

        try {
            $templates->delete($tenantId, $id);

            $this->auditLog('MAILING_LABEL_TEMPLATE_DELETE', 'mailing_label_templates', $id, $old, [], $tenantId);
            $this->respond(true, ['label_templates' => $templates->list($tenantId, false)], 'Modelo de etiqueta inativado.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao inativar modelo de etiqueta', $exception);
            $this->respond(false, [], 'Não foi possível inativar o modelo de etiqueta.', 500);
        }
    }

    #[OA\Get(
        path: '/api/mailing/email-templates',
        operationId: 'mailingEmailTemplates',
        summary: 'Lista templates de e-mail do tenant',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Templates retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function emailTemplates(): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $templates = (new MailingEmailTemplateRepository())->list($tenantId, (int) ($user['id'] ?? 0));
        $this->respond(true, ['templates' => $templates], 'Templates de e-mail carregados.');
    }

    #[OA\Post(
        path: '/api/mailing/email-templates',
        operationId: 'mailingEmailTemplateStore',
        summary: 'Criar template de e-mail de mala direta',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'subject', 'body_html'],
                properties: [
                    new OA\Property(property: 'name',       type: 'string'),
                    new OA\Property(property: 'subject',    type: 'string'),
                    new OA\Property(property: 'body_html',  type: 'string'),
                    new OA\Property(property: 'body_text',  type: 'string', nullable: true),
                    new OA\Property(property: 'is_default', type: 'integer', enum: [0, 1]),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Template criado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function emailTemplateStore(): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $userId = (int) ($user['id'] ?? 0);
        try {
            $data = $this->normalizeEmailTemplatePayload($this->jsonPayload());
        } catch (\InvalidArgumentException $exception) {
            $this->respond(false, [], $exception->getMessage(), 422);
            return;
        }

        try {
            $id = (new MailingEmailTemplateRepository())->create($tenantId, $userId, $data);
            $this->auditLog('MAILING_EMAIL_TEMPLATE_CREATE', 'mailing_email_templates', $id, [], $data, $tenantId);
            $this->respond(true, ['id' => $id], 'Template de e-mail criado.', 201);
        } catch (Throwable $exception) {
            $this->logError('Erro ao criar template de e-mail', $exception);
            $this->respond(false, [], 'Não foi possível criar o template.', 500);
        }
    }

    #[OA\Put(
        path: '/api/mailing/email-templates',
        operationId: 'mailingEmailTemplateUpdate',
        summary: 'Atualizar template de e-mail de mala direta',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'subject', 'body_html'],
                properties: [
                    new OA\Property(property: 'name',       type: 'string'),
                    new OA\Property(property: 'subject',    type: 'string'),
                    new OA\Property(property: 'body_html',  type: 'string'),
                    new OA\Property(property: 'body_text',  type: 'string', nullable: true),
                    new OA\Property(property: 'is_default', type: 'integer', enum: [0, 1]),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Template atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Template nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function emailTemplateUpdate(array $params = []): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $userId = (int) ($user['id'] ?? 0);
        $id = $this->resolveId($params);
        $templates = new MailingEmailTemplateRepository();
        $old = $templates->fetch($tenantId, $id);
        if ($old === null) {
            $this->respond(false, [], 'Template de e-mail não encontrado.', 404);
            return;
        }

        try {
            $data = $this->normalizeEmailTemplatePayload($this->jsonPayload());
        } catch (\InvalidArgumentException $exception) {
            $this->respond(false, [], $exception->getMessage(), 422);
            return;
        }

        try {
            $templates->update($tenantId, $id, $userId, $data);
            $this->auditLog('MAILING_EMAIL_TEMPLATE_UPDATE', 'mailing_email_templates', $id, $old, $data, $tenantId);
            $this->respond(true, [], 'Template de e-mail atualizado.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao atualizar template de e-mail', $exception);
            $this->respond(false, [], 'Não foi possível atualizar o template.', 500);
        }
    }

    #[OA\Delete(
        path: '/api/mailing/email-templates',
        operationId: 'mailingEmailTemplateDelete',
        summary: 'Inativar template de e-mail de mala direta',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Template inativado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Template nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function emailTemplateDelete(array $params = []): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId($params);
        $templates = new MailingEmailTemplateRepository();
        $old = $templates->fetch($tenantId, $id);
        if ($old === null) {
            $this->respond(false, [], 'Template de e-mail não encontrado.', 404);
            return;
        }

        $templates->delete($tenantId, $id);
        $this->auditLog('MAILING_EMAIL_TEMPLATE_DELETE', 'mailing_email_templates', $id, $old, [], $tenantId);
        $this->respond(true, [], 'Template de e-mail inativado.');
    }

    #[OA\Get(
        path: '/api/mailing/campaigns',
        operationId: 'mailingCampaigns',
        summary: 'Lista campanhas de e-mail do tenant',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Campanhas retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function campaigns(): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $campaigns = (new MailingCampaignRepository())->list($this->tenantId($user));
        $this->respond(true, ['campaigns' => $campaigns], 'Campanhas carregadas.');
    }

    #[OA\Get(
        path: '/api/mailing/campaigns/preview',
        operationId: 'mailingCampaignPreview',
        summary: 'Pre-visualizar destinatarios e contagem antes de criar campanha',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'activity_id',          in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'regime_id',            in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_size_id',      in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Previa da campanha carregada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'SMTP nao habilitado para mala direta.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function campaignPreview(): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $smtp = $this->smtpSettings($tenantId);
            if ((int) ($smtp['enabled'] ?? 0) !== 1 || (int) ($smtp['allow_mailing'] ?? 0) !== 1) {
                $this->respond(false, [], 'SMTP não está liberado para Mala Direta.', 422);
                return;
            }

            $this->respond(
                true,
                (new MailingCampaignService())->preview($tenantId, $this->filters()),
                'Prévia da campanha carregada.'
            );
        } catch (Throwable $exception) {
            $this->logError('Erro ao montar prévia de campanha de mala direta', $exception);
            $this->respond(false, [], 'Não foi possível verificar destinatários.', 500);
        }
    }

    #[OA\Get(
        path: '/api/mailing/queue',
        operationId: 'mailingQueue',
        summary: 'Consultar fila de e-mails de uma campanha',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'campaign_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Fila da campanha retornada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Campanha invalida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function queue(): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $campaignId = $this->intQuery('campaign_id');
        if ($campaignId <= 0) {
            $this->respond(false, [], 'Campanha inválida.', 422);
            return;
        }

        $rows = (new MailingCampaignRepository())->queue($this->tenantId($user), $campaignId);
        $this->respond(true, ['queue' => $rows], 'Fila da campanha carregada.');
    }

    #[OA\Post(
        path: '/api/mailing/campaigns',
        operationId: 'mailingCampaignCreate',
        summary: 'Criar campanha de e-mail e enfileirar destinatarios',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'template_id',       type: 'integer', nullable: true),
                    new OA\Property(property: 'name',              type: 'string', nullable: true),
                    new OA\Property(property: 'campaign_message',  type: 'string', nullable: true),
                    new OA\Property(property: 'filters',           type: 'object', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Campanha criada e fila gerada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Template invalido, SMTP nao liberado ou nenhum destinatario elegivel.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function campaignCreate(): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $userId = (int) ($user['id'] ?? 0);
        $payload = $this->jsonPayload();

        $smtp = $this->smtpSettings($tenantId);
        if ((int) ($smtp['enabled'] ?? 0) !== 1 || (int) ($smtp['allow_mailing'] ?? 0) !== 1) {
            $this->respond(false, [], 'SMTP não está liberado para Mala Direta.', 422);
            return;
        }

        $filters = is_array($payload['filters'] ?? null) ? array_merge($this->emptyFilters(), $payload['filters']) : $this->filters();
        $campaignName = $this->nullableText($payload['name'] ?? '', 150)
            ?: 'Campanha ' . date('d/m/Y H:i');
        $campaignMessage = $this->nullableText($payload['campaign_message'] ?? '', 60000) ?? '';

        try {
            $result = (new MailingCampaignService())->create(
                $tenantId,
                $userId,
                (int) ($payload['template_id'] ?? 0),
                $campaignName,
                $campaignMessage,
                $filters
            );

            if (($result['status'] ?? '') === 'invalid_template') {
                $this->respond(false, [], 'Template de e-mail inválido.', 422);
                return;
            }

            if (($result['status'] ?? '') === 'no_recipients') {
                $this->respond(false, [], 'Nenhum destinatário com e-mail elegível e consentimento válido.', 422);
                return;
            }

            if (($result['status'] ?? '') === 'duplicate') {
                $this->respond(false, [
                    'campaign_id' => (int) ($result['campaign_id'] ?? 0),
                    'status' => (string) ($result['campaign_status'] ?? ''),
                ], 'Já existe uma campanha igual pendente. Processe a fila existente ou altere a mensagem/filtros antes de criar outra.', 422);
                return;
            }

            $campaignId = (int) ($result['campaign_id'] ?? 0);
            $queuedCount = (int) ($result['queued_count'] ?? 0);
            $this->auditLog('MAILING_EMAIL_CAMPAIGN_CREATE', 'mailing_email_campaigns', $campaignId, [], [
                'template_id' => (int) ($result['template_id'] ?? 0),
                'filters' => $filters,
                'queued_count' => $queuedCount,
                'campaign_message_present' => $campaignMessage !== '',
            ], $tenantId);
            $this->respond(true, ['campaign_id' => $campaignId, 'queued_count' => $queuedCount], 'Campanha criada e fila gerada.', 201);
        } catch (Throwable $exception) {
            $this->logError('Erro ao criar campanha de e-mail', $exception);
            $this->respond(false, [], 'Não foi possível criar a campanha.', 500);
        }
    }

    #[OA\Post(
        path: '/api/mailing/process',
        operationId: 'mailingProcessEmailQueue',
        summary: 'Processar fila de e-mails pendentes do tenant (envio via SMTP)',
        tags: ['Mala Direta'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Resultado do processamento da fila.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function campaignCancel(array $params = []): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId($params);

        if ($id <= 0) {
            $this->respond(false, [], 'Campanha inválida.', 422);
            return;
        }

        try {
            $db = Database::getInstance()->getConnection();

            $stmt = $db->prepare(
                'SELECT id, name, status FROM mailing_email_campaigns
                 WHERE id = :id AND tenant_id = :tenant_id
                 LIMIT 1'
            );
            $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);
            $campaign = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($campaign === false) {
                $this->respond(false, [], 'Campanha não encontrada.', 404);
                return;
            }

            if (!in_array($campaign['status'], ['queued', 'processing', 'draft'], true)) {
                $this->respond(false, [], 'Somente campanhas em fila ou processando podem ser canceladas.', 422);
                return;
            }

            $db->prepare(
                "UPDATE mailing_email_queue
                 SET status = 'skipped', updated_at = NOW()
                 WHERE campaign_id = :campaign_id AND status IN ('queued', 'failed')"
            )->execute(['campaign_id' => $id]);

            $db->prepare(
                "UPDATE mailing_email_campaigns
                 SET status = 'cancelled', updated_at = NOW()
                 WHERE id = :id AND tenant_id = :tenant_id"
            )->execute(['id' => $id, 'tenant_id' => $tenantId]);

            $this->auditLog('MAILING_EMAIL_CAMPAIGN_CANCEL', 'mailing_email_campaigns', $id, $campaign, ['status' => 'cancelled'], $tenantId);
            $this->respond(true, [], 'Campanha cancelada.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao cancelar campanha de e-mail', $exception);
            $this->respond(false, [], 'Não foi possível cancelar a campanha.', 500);
        }
    }

    public function emailTemplatePreview(): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = $this->jsonPayload();
        $id = $this->intQuery('id');

        if ($id > 0) {
            $template = (new MailingEmailTemplateRepository())->fetch($tenantId, $id);
            if ($template === null) {
                $this->respond(false, [], 'Template não encontrado.', 404);
                return;
            }
            $bodyHtml = (string) ($template['body_html'] ?? '');
        } else {
            $bodyHtml = mb_substr(trim((string) ($payload['body_html'] ?? '')), 0, 60000);
        }

        if ($bodyHtml === '') {
            $this->respond(false, [], 'Template vazio.', 422);
            return;
        }

        $tenantName = (string) ($user['tenant_name'] ?? 'Sindicato');

        $sample = [
            '{logo}' => '<img src="https://placehold.co/240x80/e8eaf6/3f51b5?text=Logo+do+Sindicato" alt="Logo" style="max-height:80px;max-width:240px;">',
            '{logo_assinatura}' => '<img src="https://placehold.co/120x40/e8eaf6/3f51b5?text=Logo" alt="Logo" style="max-height:40px;max-width:120px;">',
            '{contribuinte}' => 'EMPRESA EXEMPLO LTDA',
            '{fantasia}' => 'Empresa Exemplo',
            '{cnpj}' => '12.345.678/0001-90',
            '{cidade}' => 'Araraquara',
            '{uf}' => 'SP',
            '{escritorio}' => 'Escritório Modelo Contabilidade',
            '{quantidade_contribuintes}' => '2',
            '{contribuintes_lista}' => '• EMPRESA EXEMPLO LTDA (12.345.678/0001-90)<br>• FILIAL EXEMPLO LTDA (12.345.678/0002-73)',
            '{sindicato}' => htmlspecialchars($tenantName, ENT_QUOTES, 'UTF-8'),
            '{opt_out_url}' => '#descadastro',
            '{privacy_url}' => '#privacidade',
            '{link_boleto}' => '<ul><li>EMPRESA EXEMPLO LTDA – <a href="#link-boleto-1">Ver boleto</a></li><li>FILIAL EXEMPLO LTDA – <a href="#link-boleto-2">Ver boleto</a></li></ul>',
            '{link_boleto_sindical}' => '<a href="#link-boleto-sindical-exemplo">Ver boleto sindical</a>',
            '{link_boleto_patronal}' => '<a href="#link-boleto-patronal-exemplo">Ver boleto patronal</a>',
            '{mensagem}' => '<p style="background:#fff3cd;padding:8px 12px;border-radius:4px;border-left:3px solid #f0b429"><em>Esta é uma mensagem de exemplo para visualizar o modelo de e-mail.</em></p>',
        ];

        $rendered = str_replace(array_keys($sample), array_values($sample), $bodyHtml);
        $this->respond(true, ['html' => (new MailingCampaignService())->wrapForPreview($rendered)], 'Prévia gerada.');
    }

    public function processEmailQueue(): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $result = (new MailingEmailQueueService())->process($tenantId, $this->mailingProcessLimit($tenantId));
        $this->respond(true, $result, 'Processamento da fila executado.');
    }

    /**
     * POST /api/mailing/queue/retry?campaign_id=X[&id=Y]
     * Reenfileira itens que falharam por limite do provedor SMTP, após 1h da falha.
     */
    public function queueRetry(): void
    {
        $user = $this->requireEmailAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $campaignId = $this->intQuery('campaign_id');
        $queueId = $this->intQuery('id');
        if ($campaignId <= 0) {
            $this->respond(false, [], 'Campanha inválida.', 422);
            return;
        }

        try {
            $db = Database::getInstance()->getConnection();
            $sql = "UPDATE mailing_email_queue
                    SET status = 'queued', attempts = 0, next_attempt_at = NULL
                    WHERE tenant_id = :tenant_id AND campaign_id = :campaign_id
                      AND status = 'failed'
                      AND (last_error LIKE 'O provedor SMTP recusou ou adiou%'
                           OR last_error LIKE 'O servidor SMTP não respondeu dentro do tempo limite%'
                           OR last_error LIKE 'Falha ao conectar ao servidor SMTP%')
                      AND updated_at <= DATE_SUB(NOW(), INTERVAL 1 HOUR)";
            $params = ['tenant_id' => $tenantId, 'campaign_id' => $campaignId];
            if ($queueId > 0) {
                $sql .= ' AND id = :id';
                $params['id'] = $queueId;
            }
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $count = $stmt->rowCount();

            if ($count > 0) {
                $db->prepare(
                    "UPDATE mailing_email_campaigns c
                     SET c.status = 'processing',
                         c.failed_count = (SELECT COUNT(*) FROM mailing_email_queue q WHERE q.campaign_id = c.id AND q.status = 'failed')
                     WHERE c.id = :id AND c.tenant_id = :tenant_id"
                )->execute(['id' => $campaignId, 'tenant_id' => $tenantId]);
                $this->auditLog('MAILING_EMAIL_QUEUE_RETRY', 'mailing_email_queue', $queueId ?: $campaignId, [], ['requeued' => $count], $tenantId);
            }

            $message = $count > 0
                ? "{$count} e-mail(s) reenfileirado(s). Use \"Processar fila\" para enviar."
                : 'Nenhum item liberado para nova tentativa (aguarde 1h após a falha por limite).';
            $this->respond($count > 0, ['requeued' => $count], $message, $count > 0 ? 200 : 422);
        } catch (Throwable $exception) {
            $this->logError('Erro ao reenfileirar e-mails da mala direta', $exception);
            $this->respond(false, [], 'Não foi possível reenfileirar.', 500);
        }
    }

    public function optOut(): void
    {
        $token = trim((string) ($_GET['token'] ?? ''));

        header('Content-Type: text/html; charset=utf-8');
        try {
            $result = (new MailingOptOutService())->process($token);
            http_response_code((int) ($result['http_status'] ?? 200));
        } catch (Throwable $exception) {
            $this->logError('Erro ao processar opt-out de mala direta', $exception);
            http_response_code(500);
            $result = [
                'title' => 'Não foi possível concluir o descadastro',
                'message' => 'O suporte técnico já recebeu o diagnóstico.',
                'detail' => 'Tente novamente em instantes ou entre em contato com o sindicato.',
                'privacy_url' => '',
            ];
        }

        echo (new MailingOptOutPageRenderer())->render($result);
    }

    private function requireAccess(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requireTenantFeature('mailing', $json) === null) {
            return null;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_MAILING, $json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_MAILING_VIEW, $json);
    }

    private function requireExportAccess(bool $json = false): ?array
    {
        $user = $this->requireAccess($json);

        if ($user === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_MAILING_EXPORT, $json);
    }

    private function requireEmailAccess(bool $json = false): ?array
    {
        $user = $this->requireAccess($json);

        if ($user === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_MAILING_EMAIL, $json);
    }

    private function filters(): array
    {
        $boletoEmailDelivery = (string) ($_GET['boleto_email_delivery'] ?? '');

        return [
            'city_id' => $this->intQuery('city_id'),
            'accountant_city' => $this->stringQuery('accountant_city'),
            'activity_id' => $this->intQuery('activity_id'),
            'regime_id' => $this->intQuery('regime_id'),
            'company_size_id' => $this->intQuery('company_size_id'),
            'accountant_id' => $this->intQuery('accountant_id'),
            'company_id' => $this->intQuery('company_id'),
            'status_repis' => $this->stringQuery('status_repis'),
            'registered_from' => $this->dateQuery('registered_from'),
            'registered_to' => $this->dateQuery('registered_to'),
            'include_incomplete_address' => $this->stringQuery('include_incomplete_address') === '1' ? 1 : 0,
            'paid_only' => $this->stringQuery('paid_only') === '1' ? 1 : 0,
            'email_only' => $this->stringQuery('email_only') === '1' ? 1 : 0,
            'exercise_year' => $this->intQuery('exercise_year'),
            'contribution_type_id' => $this->intQuery('contribution_type_id'),
            'paid_from' => $this->dateQuery('paid_from'),
            'paid_to' => $this->dateQuery('paid_to'),
            'open_boleto_exercise_year' => $this->intQuery('open_boleto_exercise_year'),
            'open_boleto_contribution_type_id' => $this->intQuery('open_boleto_contribution_type_id'),
            'boleto_email_delivery' => in_array($boletoEmailDelivery, ['without_email', 'with_email'], true)
                ? $boletoEmailDelivery
                : '',
        ];
    }

    /** @param array<string, mixed> $filters
     *  @return array<string, mixed>
     */
    private function resolveRecipientFilters(int $tenantId, array $filters): array
    {
        $delivery = (string) ($filters['boleto_email_delivery'] ?? '');
        if (!in_array($delivery, ['without_email', 'with_email'], true)) {
            return $filters;
        }

        $companyIds = (new MailingBoletoScopeService())->companyIdsForEmailDelivery($tenantId, $filters, $delivery);
        $filters['company_ids'] = $companyIds;
        $filters['require_direct_mail'] = 0;

        return $filters;
    }

    private function emptyFilters(): array
    {
        return [
            'city_id' => 0,
            'accountant_city' => '',
            'activity_id' => 0,
            'regime_id' => 0,
            'company_size_id' => 0,
            'accountant_id' => 0,
            'company_id' => 0,
            'status_repis' => '',
            'registered_from' => '',
            'registered_to' => '',
            'include_incomplete_address' => 0,
            'paid_only' => 0,
            'email_only' => 0,
            'exercise_year' => 0,
            'contribution_type_id' => 0,
            'paid_from' => '',
            'paid_to' => '',
            'open_boleto_exercise_year' => 0,
            'open_boleto_contribution_type_id' => 0,
            'boleto_email_delivery' => '',
        ];
    }

    private function smtpSettings(int $tenantId): array
    {
        return (new TenantSmtpRepository())->settings($tenantId);
    }

    private function mailingProcessLimit(int $tenantId): int
    {
        return (new TenantSmtpRepository())->mailingProcessLimit($tenantId);
    }

    private function normalizeEmailTemplatePayload(array $payload): array
    {
        return [
            'name' => $this->requiredText($payload['name'] ?? '', 120, 'Nome do template é obrigatório.'),
            'subject' => $this->requiredText($payload['subject'] ?? '', 180, 'Assunto é obrigatório.'),
            'body_html' => $this->requiredText($payload['body_html'] ?? '', 60000, 'Modelo visual do e-mail é obrigatório.'),
            'body_text' => $this->nullableText($payload['body_text'] ?? '', 60000),
            'is_default' => !empty($payload['is_default']) ? 1 : 0,
        ];
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function recipientRowsForView(array $rows, array $user): array
    {
        if ($this->hasPermission(Permissions::TENANT_MAILING_EXPORT, $user)) {
            return $rows;
        }

        return array_map(static function (array $row): array {
            $row['cnpj'] = DataMasker::maskDocument((string) ($row['cnpj'] ?? ''));
            $row['phone'] = DataMasker::maskPhone((string) ($row['phone'] ?? ''));
            $row['email_1'] = DataMasker::maskEmail((string) ($row['email_1'] ?? ''));
            $row['accountant_email'] = DataMasker::maskEmail((string) ($row['accountant_email'] ?? ''));

            return $row;
        }, $rows);
    }

    private function normalizeTemplatePayload(array $payload): array
    {
        $type = (string) ($payload['template_type'] ?? 'adhesive');
        $type = in_array($type, ['adhesive', 'envelope', 'malote'], true) ? $type : 'adhesive';
        $orientation = (string) ($payload['orientation'] ?? 'portrait');
        $orientation = in_array($orientation, ['portrait', 'landscape'], true) ? $orientation : 'portrait';

        return [
            'name' => $this->requiredText($payload['name'] ?? '', 120, 'Nome do modelo é obrigatório.'),
            'template_type' => $type,
            'paper_size' => in_array(($payload['paper_size'] ?? 'A4'), ['A4', 'LETTER', 'CUSTOM'], true) ? (string) $payload['paper_size'] : 'A4',
            'orientation' => $orientation,
            'columns_count' => $this->intBetween($payload['columns_count'] ?? 2, 1, 6),
            'rows_count' => $this->intBetween($payload['rows_count'] ?? 5, 1, 20),
            'margin_top_mm' => $this->decimalBetween($payload['margin_top_mm'] ?? 12, 0, 80),
            'margin_right_mm' => $this->decimalBetween($payload['margin_right_mm'] ?? 10, 0, 80),
            'margin_bottom_mm' => $this->decimalBetween($payload['margin_bottom_mm'] ?? 12, 0, 80),
            'margin_left_mm' => $this->decimalBetween($payload['margin_left_mm'] ?? 10, 0, 80),
            'label_width_mm' => $this->decimalBetween($payload['label_width_mm'] ?? 92, 10, 300),
            'label_height_mm' => $this->decimalBetween($payload['label_height_mm'] ?? 52, 10, 300),
            'gap_x_mm' => $this->decimalBetween($payload['gap_x_mm'] ?? 4, 0, 50),
            'gap_y_mm' => $this->decimalBetween($payload['gap_y_mm'] ?? 2, 0, 50),
            'padding_inside_y_mm' => $this->decimalBetween($payload['padding_inside_y_mm'] ?? 7, 0, 30),
            'padding_inside_x_mm' => $this->decimalBetween($payload['padding_inside_x_mm'] ?? 6, 0, 30),
            'font_size_pt' => $this->decimalBetween($payload['font_size_pt'] ?? 9, 5, 24),
            'show_sender' => !empty($payload['show_sender']) ? 1 : 0,
            'show_document' => !empty($payload['show_document']) ? 1 : 0,
            'show_contact' => !empty($payload['show_contact']) ? 1 : 0,
            'show_contribution_info' => !empty($payload['show_contribution_info']) ? 1 : 0,
            'uppercase_name' => array_key_exists('uppercase_name', $payload) ? (!empty($payload['uppercase_name']) ? 1 : 0) : 1,
            'extra_text' => $this->nullableText($payload['extra_text'] ?? '', 255),
            'is_default' => !empty($payload['is_default']) ? 1 : 0,
        ];
    }

    private function senderProfile(int $tenantId, array $user): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT name, cnpj, subdominio, address, address_number, address_complement, district, city, state, zip_code, phone, contribution_email, email
             FROM tenants
             WHERE id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $tenant = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
        $address = trim((string) ($tenant['address'] ?? '') . ', ' . (string) ($tenant['address_number'] ?? ''), ' ,');
        $city = trim((string) ($tenant['city'] ?? '') . '/' . (string) ($tenant['state'] ?? ''), '/');
        $email = (string) (($tenant['contribution_email'] ?? '') ?: ($tenant['email'] ?? ''));

        return [
            'name' => (string) ($tenant['name'] ?? ($user['tenant_name'] ?? 'Sindicato')),
            'subdominio' => (string) ($tenant['subdominio'] ?? ''),
            'document' => (string) ($tenant['cnpj'] ?? ''),
            'address_line' => trim($address . ' ' . (string) ($tenant['address_complement'] ?? '')),
            'city_line' => $city,
            'zip_code' => (string) ($tenant['zip_code'] ?? ''),
            'contact_line' => trim((string) ($tenant['phone'] ?? '') . ' ' . $email),
        ];
    }

    private function contributionInfoLine(): string
    {
        $parts = [];
        if ($this->intQuery('exercise_year') > 0) {
            $parts[] = 'Exercício ' . $this->intQuery('exercise_year');
        }
        if ($this->intQuery('contribution_type_id') > 0) {
            $parts[] = 'Contribuição selecionada';
        }
        if ($this->dateQuery('paid_from') !== '' || $this->dateQuery('paid_to') !== '') {
            $parts[] = 'Pagante no período';
        }

        return implode(' · ', $parts);
    }

    private function cards(array $rows): array
    {
        return $this->cardsForDestination($rows, 'contribuinte');
    }

    private function cardsForDestination(array $rows, string $destination): array
    {
        $complete = 0;
        $email = 0;

        foreach ($rows as $row) {
            $isComplete = $destination === 'escritorio'
                ? !empty($row['accountant_address_complete'])
                : !empty($row['address_complete']);
            if ($isComplete) {
                $complete++;
            }

            $emailValue = $destination === 'escritorio'
                ? ($row['accountant_email'] ?? '')
                : ($row['email_1'] ?? '');
            if (trim((string) $emailValue) !== '') {
                $email++;
            }
        }

        return [
            'eligible' => count($rows),
            'address_complete' => $complete,
            'address_incomplete' => count($rows) - $complete,
            'with_email' => $email,
        ];
    }

    private function deduplicateByAccountant(array $rows): array
    {
        $seen = [];
        $result = [];

        foreach ($rows as $row) {
            $accountantId = (int) ($row['accountant_id'] ?? 0);
            if ($accountantId <= 0 || isset($seen[$accountantId])) {
                continue;
            }
            $seen[$accountantId] = true;
            $result[] = $row;
        }

        return $result;
    }

    private function sortLabelRows(array $rows, string $destination = 'contribuinte'): array
    {
        $colName = mb_strtolower(trim($this->stringQuery('sort_col_name')), 'UTF-8');
        $dir = $this->stringQuery('sort_dir') === 'desc' ? 'desc' : 'asc';

        if ($colName === '') {
            $isEscritorio = $destination === 'escritorio';
            usort($rows, function (array $a, array $b) use ($isEscritorio): int {
                $cityA = mb_strtolower(trim((string) ($a[$isEscritorio ? 'accountant_city' : 'city_line'] ?? '')), 'UTF-8');
                $cityB = mb_strtolower(trim((string) ($b[$isEscritorio ? 'accountant_city' : 'city_line'] ?? '')), 'UTF-8');
                $cmp = strcmp($cityA, $cityB);
                if ($cmp !== 0) {
                    return $cmp;
                }
                $nameA = mb_strtolower(trim((string) ($a[$isEscritorio ? 'accountant_name' : 'razao_social'] ?? '')), 'UTF-8');
                $nameB = mb_strtolower(trim((string) ($b[$isEscritorio ? 'accountant_name' : 'razao_social'] ?? '')), 'UTF-8');
                return strcmp($nameA, $nameB);
            });
            return $rows;
        }

        $fieldMap = [
            'contribuinte' => 'razao_social',
            'endere'       => 'address_line',
            'cidade'       => 'city_line',
            'cep'          => 'city_line',
            'contato'      => 'phone',
            'enquadramento' => 'company_size_acronym',
            'status'       => 'address_complete',
        ];

        $sortField = null;
        foreach ($fieldMap as $key => $field) {
            if (str_contains($colName, $key) || str_contains($key, $colName)) {
                $sortField = $field;
                break;
            }
        }

        if ($sortField === null) {
            return $rows;
        }

        usort($rows, function (array $a, array $b) use ($sortField, $dir): int {
            $aVal = mb_strtolower(trim((string) ($a[$sortField] ?? '')), 'UTF-8');
            $bVal = mb_strtolower(trim((string) ($b[$sortField] ?? '')), 'UTF-8');
            $cmp = strcmp($aVal, $bVal);
            return $dir === 'desc' ? -$cmp : $cmp;
        });

        return $rows;
    }

    private function requiredText(mixed $value, int $maxLength, string $message): string
    {
        $text = trim((string) $value);
        if ($text === '') {
            throw new \InvalidArgumentException($message);
        }

        return mb_substr($text, 0, $maxLength);
    }

    private function nullableText(mixed $value, int $maxLength): ?string
    {
        $text = trim((string) $value);
        return $text !== '' ? mb_substr($text, 0, $maxLength) : null;
    }

    private function intBetween(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }

    private function decimalBetween(mixed $value, float $min, float $max): float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', $value);
        }

        return round(max($min, min($max, (float) $value)), 2);
    }

    /** @return array{start_row:int, start_col:int} */
    private function labelPrintOffset(): array
    {
        $startRow = $this->intQuery('start_row');
        $startCol = $this->intQuery('start_col');

        return [
            'start_row' => $startRow > 0 ? $startRow : 1,
            'start_col' => $startCol > 0 ? $startCol : 1,
        ];
    }

    private function intQuery(string $key): int
    {
        return max(0, (int) ($_GET[$key] ?? 0));
    }

    private function jsonPayload(): array
    {
        return json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    }

    private function resolveId(array $params): int
    {
        $id = (int) ($params['id'] ?? $_GET['id'] ?? 0);

        return $id > 0 ? $id : 0;
    }

    private function stringQuery(string $key): string
    {
        return trim((string) ($_GET[$key] ?? ''));
    }

    private function dateQuery(string $key): string
    {
        $value = trim((string) ($_GET[$key] ?? ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private function logError(string $message, Throwable $exception): void
    {
        Logger::write($message, 'ERROR', [
            'error' => $exception->getMessage(),
            'route' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
        ]);
    }
}
