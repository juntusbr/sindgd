<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Services\MailingEmailQueueService;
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
            'title' => 'Mala Direta',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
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

            $this->respond(true, [
                'cities' => $this->cityOptions($tenantId),
                'activities' => $this->activityOptions($tenantId),
                'regimes' => $this->options('regimes', 'name', $tenantId),
                'company_sizes' => $this->sizeOptions($tenantId),
                'accountants' => $this->options('accountants', 'name', $tenantId),
                'companies' => $this->companyOptions($tenantId),
                'years' => $this->years($tenantId),
                'contribution_types' => $this->options('contribution_types', 'description', $tenantId),
                'label_templates' => $this->labelTemplates($tenantId),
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
            $filters = $this->filters();
            $rows = $this->recipientRows($tenantId, $filters, self::LIMIT_LIST);

            $this->respond(true, [
                'cards' => $this->cards($rows),
                'rows' => $this->recipientRowsForView($rows, $user),
            ], 'Destinatários carregados.');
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
        $filters = $this->filters();

        try {
            $rows = $this->recipientRows($tenantId, $filters, self::LIMIT_EXPORT);
            $cards = $this->cards($rows);

            $this->auditLog('MAILING_EXPORT', 'mailing', null, [], [
                'filters' => $filters,
                'row_count' => count($rows),
                'incomplete_address' => $cards['address_incomplete'],
            ], $tenantId);
            Logger::write('Exportação de mala direta solicitada', 'INFO', [
                'tenant_id' => $tenantId,
                'filters' => $filters,
                'row_count' => count($rows),
                'incomplete_address' => $cards['address_incomplete'],
            ]);

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="mala_direta_' . date('Ymd_His') . '.csv"');

            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fputcsv($output, [
                'Razão Social',
                'CNPJ',
                'Logradouro',
                'Número',
                'Complemento',
                'Bairro',
                'Cidade',
                'UF',
                'CEP',
                'Telefone',
                'Email Principal',
                'Endereço Completo',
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
        $filters = $this->filters();

        try {
            $rows = $this->recipientRows($tenantId, $filters, self::LIMIT_EXPORT);
            $rows = $this->sortLabelRows($rows);
            $cards = $this->cards($rows);
            $template = $this->labelTemplateForPrint($tenantId, $this->intQuery('template_id'));

            $this->auditLog('MAILING_LABELS_PRINT', 'mailing', null, [], [
                'filters' => $filters,
                'template_id' => (int) ($template['id'] ?? 0),
                'row_count' => count($rows),
                'incomplete_address' => $cards['address_incomplete'],
            ], $tenantId);
            Logger::write('Impressão de etiquetas de mala direta solicitada', 'INFO', [
                'tenant_id' => $tenantId,
                'filters' => $filters,
                'template_id' => (int) ($template['id'] ?? 0),
                'row_count' => count($rows),
                'incomplete_address' => $cards['address_incomplete'],
            ]);

            header('Content-Type: text/html; charset=utf-8');
            echo $this->labelsHtml($rows, $user, $cards, $template, $this->senderProfile($tenantId, $user));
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
                'templates' => $this->labelTemplates($this->tenantId($user), false),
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
            $pdo = Database::getInstance()->getConnection();
            $pdo->beginTransaction();
            if ($data['is_default'] === 1) {
                $this->clearDefaultTemplates($tenantId, $pdo);
            }
            $statement = $pdo->prepare(
                'INSERT INTO mailing_label_templates
                    (tenant_id, name, template_type, paper_size, orientation, columns_count, rows_count,
                     margin_top_mm, margin_right_mm, margin_bottom_mm, margin_left_mm,
                     label_width_mm, label_height_mm, gap_x_mm, gap_y_mm, font_size_pt,
                     show_sender, show_document, show_contact, show_contribution_info,
                     uppercase_name, extra_text, is_default, status)
                 VALUES
                    (:tenant_id, :name, :template_type, :paper_size, :orientation, :columns_count, :rows_count,
                     :margin_top_mm, :margin_right_mm, :margin_bottom_mm, :margin_left_mm,
                     :label_width_mm, :label_height_mm, :gap_x_mm, :gap_y_mm, :font_size_pt,
                     :show_sender, :show_document, :show_contact, :show_contribution_info,
                     :uppercase_name, :extra_text, :is_default, 1)'
            );
            $statement->execute(['tenant_id' => $tenantId] + $data);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();

            $this->auditLog('MAILING_LABEL_TEMPLATE_CREATE', 'mailing_label_templates', $id, [], $data, $tenantId);
            $this->respond(true, [
                'id' => $id,
                'template' => $this->fetchTemplate($tenantId, $id),
                'label_templates' => $this->labelTemplates($tenantId, false),
            ], 'Modelo de etiqueta criado.', 201);
        } catch (Throwable $exception) {
            if (Database::getInstance()->getConnection()->inTransaction()) {
                Database::getInstance()->getConnection()->rollBack();
            }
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
        $old = $this->fetchTemplate($tenantId, $id);
        if ($old === null) {
            $this->respond(false, [], 'Modelo de etiqueta não encontrado.', 404);
            return;
        }

        try {
            $data = $this->normalizeTemplatePayload($this->jsonPayload());
            $pdo = Database::getInstance()->getConnection();
            $pdo->beginTransaction();
            if ($data['is_default'] === 1) {
                $this->clearDefaultTemplates($tenantId, $pdo);
            }
            $statement = $pdo->prepare(
                'UPDATE mailing_label_templates
                 SET name = :name, template_type = :template_type, paper_size = :paper_size,
                     orientation = :orientation, columns_count = :columns_count, rows_count = :rows_count,
                     margin_top_mm = :margin_top_mm, margin_right_mm = :margin_right_mm,
                     margin_bottom_mm = :margin_bottom_mm, margin_left_mm = :margin_left_mm,
                     label_width_mm = :label_width_mm, label_height_mm = :label_height_mm,
                     gap_x_mm = :gap_x_mm, gap_y_mm = :gap_y_mm, font_size_pt = :font_size_pt,
                     show_sender = :show_sender, show_document = :show_document,
                     show_contact = :show_contact, show_contribution_info = :show_contribution_info,
                     uppercase_name = :uppercase_name, extra_text = :extra_text,
                     is_default = :is_default
                 WHERE id = :id AND tenant_id = :tenant_id'
            );
            $statement->execute(['id' => $id, 'tenant_id' => $tenantId] + $data);
            $pdo->commit();

            $this->auditLog('MAILING_LABEL_TEMPLATE_UPDATE', 'mailing_label_templates', $id, $old, $data, $tenantId);
            $this->respond(true, [
                'template' => $this->fetchTemplate($tenantId, $id),
                'label_templates' => $this->labelTemplates($tenantId, false),
            ], 'Modelo de etiqueta atualizado.');
        } catch (Throwable $exception) {
            if (Database::getInstance()->getConnection()->inTransaction()) {
                Database::getInstance()->getConnection()->rollBack();
            }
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
        $old = $this->fetchTemplate($tenantId, $id);
        if ($old === null) {
            $this->respond(false, [], 'Modelo de etiqueta não encontrado.', 404);
            return;
        }

        try {
            Database::getInstance()->getConnection()->prepare(
                'UPDATE mailing_label_templates
                 SET status = 0, is_default = 0
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute(['id' => $id, 'tenant_id' => $tenantId]);

            $this->auditLog('MAILING_LABEL_TEMPLATE_DELETE', 'mailing_label_templates', $id, $old, [], $tenantId);
            $this->respond(true, ['label_templates' => $this->labelTemplates($tenantId, false)], 'Modelo de etiqueta inativado.');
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
        $this->ensureDefaultEmailTemplate($tenantId, (int) ($user['id'] ?? 0));
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, subject, body_html, body_text, is_default, status, created_at, updated_at
             FROM mailing_email_templates
             WHERE tenant_id = :tenant_id
             ORDER BY is_default DESC, status DESC, name ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $this->respond(true, ['templates' => $statement->fetchAll(PDO::FETCH_ASSOC)], 'Templates de e-mail carregados.');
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
        try {
            $data = $this->normalizeEmailTemplatePayload($this->jsonPayload());
        } catch (\InvalidArgumentException $exception) {
            $this->respond(false, [], $exception->getMessage(), 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();
        try {
            if ($data['is_default'] === 1) {
                $pdo->prepare('UPDATE mailing_email_templates SET is_default = 0 WHERE tenant_id = :tenant_id')
                    ->execute(['tenant_id' => $tenantId]);
            }
            $pdo->prepare(
                'INSERT INTO mailing_email_templates
                    (tenant_id, name, subject, body_html, body_text, is_default, status, created_by, updated_by)
                 VALUES
                    (:tenant_id, :name, :subject, :body_html, :body_text, :is_default, 1, :created_by, :updated_by)'
            )->execute([
                'tenant_id' => $tenantId,
                'created_by' => (int) ($user['id'] ?? 0),
                'updated_by' => (int) ($user['id'] ?? 0),
            ] + $data);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            $this->auditLog('MAILING_EMAIL_TEMPLATE_CREATE', 'mailing_email_templates', $id, [], $data, $tenantId);
            $this->respond(true, ['id' => $id], 'Template de e-mail criado.', 201);
        } catch (Throwable $exception) {
            $pdo->rollBack();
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
        $id = $this->resolveId($params);
        $old = $this->fetchEmailTemplate($tenantId, $id);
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

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();
        try {
            if ($data['is_default'] === 1) {
                $pdo->prepare('UPDATE mailing_email_templates SET is_default = 0 WHERE tenant_id = :tenant_id')
                    ->execute(['tenant_id' => $tenantId]);
            }
            $pdo->prepare(
                'UPDATE mailing_email_templates
                 SET name = :name, subject = :subject, body_html = :body_html, body_text = :body_text,
                     is_default = :is_default, updated_by = :user_id
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute(['id' => $id, 'tenant_id' => $tenantId, 'user_id' => (int) ($user['id'] ?? 0)] + $data);
            $pdo->commit();
            $this->auditLog('MAILING_EMAIL_TEMPLATE_UPDATE', 'mailing_email_templates', $id, $old, $data, $tenantId);
            $this->respond(true, [], 'Template de e-mail atualizado.');
        } catch (Throwable $exception) {
            $pdo->rollBack();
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
        $old = $this->fetchEmailTemplate($tenantId, $id);
        if ($old === null) {
            $this->respond(false, [], 'Template de e-mail não encontrado.', 404);
            return;
        }

        Database::getInstance()->getConnection()->prepare(
            'UPDATE mailing_email_templates SET status = 0, is_default = 0 WHERE id = :id AND tenant_id = :tenant_id'
        )->execute(['id' => $id, 'tenant_id' => $tenantId]);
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

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT mailing_email_campaigns.id, mailing_email_campaigns.name, mailing_email_campaigns.subject,
                    mailing_email_campaigns.status, mailing_email_campaigns.queued_count,
                    mailing_email_campaigns.sent_count, mailing_email_campaigns.failed_count,
                    mailing_email_campaigns.skipped_count, mailing_email_campaigns.created_at,
                    users.name AS created_by_name
             FROM mailing_email_campaigns
             LEFT JOIN users ON users.id = mailing_email_campaigns.created_by
             WHERE mailing_email_campaigns.tenant_id = :tenant_id
             ORDER BY mailing_email_campaigns.id DESC
             LIMIT 50'
        );
        $statement->execute(['tenant_id' => $this->tenantId($user)]);
        $this->respond(true, ['campaigns' => $statement->fetchAll(PDO::FETCH_ASSOC)], 'Campanhas carregadas.');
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
                $this->buildCampaignPreview($tenantId, $this->filters(), $this->mailingSettings($tenantId)),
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

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, recipient_name, recipient_email, status, attempts, last_error, sent_at, created_at
             FROM mailing_email_queue
             WHERE tenant_id = :tenant_id AND campaign_id = :campaign_id
             ORDER BY id ASC
             LIMIT 500'
        );
        $statement->execute(['tenant_id' => $this->tenantId($user), 'campaign_id' => $campaignId]);
        $rows = array_map(static function (array $row): array {
            $row['recipient_email'] = DataMasker::maskEmail((string) $row['recipient_email']);
            return $row;
        }, $statement->fetchAll(PDO::FETCH_ASSOC));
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
        $payload = $this->jsonPayload();
        $templateId = (int) ($payload['template_id'] ?? 0);
        $template = $this->fetchEmailTemplate($tenantId, $templateId > 0 ? $templateId : $this->defaultEmailTemplateId($tenantId, (int) ($user['id'] ?? 0)));
        if ($template === null || (int) ($template['status'] ?? 0) !== 1) {
            $this->respond(false, [], 'Template de e-mail inválido.', 422);
            return;
        }

        $smtp = $this->smtpSettings($tenantId);
        if ((int) ($smtp['enabled'] ?? 0) !== 1 || (int) ($smtp['allow_mailing'] ?? 0) !== 1) {
            $this->respond(false, [], 'SMTP não está liberado para Mala Direta.', 422);
            return;
        }

        $mailingSettings = $this->mailingSettings($tenantId);
        $filters = is_array($payload['filters'] ?? null) ? array_merge($this->emptyFilters(), $payload['filters']) : $this->filters();
        $preview = $this->buildCampaignPreview($tenantId, $filters, $mailingSettings);
        $rows = $preview['rows'];

        if ($rows === []) {
            $this->respond(false, [], 'Nenhum destinatário com e-mail elegível e consentimento válido.', 422);
            return;
        }

        $campaignName = $this->nullableText($payload['name'] ?? '', 150)
            ?: 'Campanha ' . date('d/m/Y H:i');
        $campaignMessage = $this->nullableText($payload['campaign_message'] ?? '', 60000) ?? '';
        $storedFilters = $this->campaignStoredFilters($filters, $campaignMessage);
        $duplicateCampaign = $this->pendingDuplicateCampaign($tenantId, (int) $template['id'], $storedFilters);
        if ($duplicateCampaign !== null) {
            $this->respond(false, [
                'campaign_id' => (int) $duplicateCampaign['id'],
                'status' => (string) $duplicateCampaign['status'],
            ], 'Já existe uma campanha igual pendente. Processe a fila existente ou altere a mensagem/filtros antes de criar outra.', 422);
            return;
        }
        $bodyHtmlTemplate = $this->campaignBodyTemplate((string) $template['body_html'], $campaignMessage);
        $bodyTextTemplate = $template['body_text'] !== null
            ? $this->campaignBodyTemplate((string) $template['body_text'], $campaignMessage)
            : null;
        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO mailing_email_campaigns
                    (tenant_id, template_id, name, subject, filters_json, status, queued_count, created_by)
                 VALUES
                    (:tenant_id, :template_id, :name, :subject, :filters_json, "queued", :queued_count, :created_by)'
            )->execute([
                'tenant_id' => $tenantId,
                'template_id' => (int) $template['id'],
                'name' => $campaignName,
                'subject' => (string) $template['subject'],
                'filters_json' => json_encode($storedFilters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'queued_count' => count($rows),
                'created_by' => (int) ($user['id'] ?? 0),
            ]);
            $campaignId = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare(
                'INSERT IGNORE INTO mailing_email_queue
                    (tenant_id, campaign_id, company_id, recipient_email, recipient_name, subject,
                     body_html, body_text, opt_out_token, status)
                 VALUES
                    (:tenant_id, :campaign_id, :company_id, :recipient_email, :recipient_name, :subject,
                     :body_html, :body_text, :opt_out_token, "queued")'
            );
            foreach ($rows as $row) {
                $recipientEmail = strtolower(trim((string) ($row['resolved_email'] ?? $row['email_1'] ?? '')));
                $companyId = array_key_exists('campaign_company_id', $row)
                    ? ($row['campaign_company_id'] !== null ? (int) $row['campaign_company_id'] : null)
                    : (int) $row['id'];
                $recipientName = (string) ($row['campaign_recipient_name'] ?? $row['razao_social']);
                $token = hash('sha256', $tenantId . '|' . (int) ($companyId ?? 0) . '|' . $recipientEmail . '|' . random_bytes(16));
                $htmlContext = $this->mailContext($row, $tenantId, $token, $campaignMessage, true);
                $textContext = $this->mailContext($row, $tenantId, $token, $campaignMessage, false);
                $insert->execute([
                    'tenant_id' => $tenantId,
                    'campaign_id' => $campaignId,
                    'company_id' => $companyId,
                    'recipient_email' => $recipientEmail,
                    'recipient_name' => $recipientName,
                    'subject' => $this->renderMailTemplate((string) $template['subject'], $textContext),
                    'body_html' => $this->renderMailTemplate($bodyHtmlTemplate, $htmlContext),
                    'body_text' => $bodyTextTemplate !== null ? $this->renderMailTemplate($bodyTextTemplate, $textContext) : null,
                    'opt_out_token' => $token,
                ]);
                $queueId = (int) $pdo->lastInsertId();
                $this->emailLog($pdo, $tenantId, $campaignId, $queueId > 0 ? $queueId : null, $companyId, 'queued', 'queued', $recipientEmail, 'Destinatário enfileirado.');
            }
            $pdo->commit();
            $this->auditLog('MAILING_EMAIL_CAMPAIGN_CREATE', 'mailing_email_campaigns', $campaignId, [], [
                'template_id' => (int) $template['id'],
                'filters' => $filters,
                'queued_count' => count($rows),
                'campaign_message_present' => $campaignMessage !== '',
            ], $tenantId);
            $this->respond(true, ['campaign_id' => $campaignId, 'queued_count' => count($rows)], 'Campanha criada e fila gerada.', 201);
        } catch (Throwable $exception) {
            $pdo->rollBack();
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

    public function optOut(): void
    {
        $token = trim((string) ($_GET['token'] ?? ''));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            http_response_code(422);
            echo 'Link de descadastro inválido.';
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $statement = $pdo->prepare(
            'SELECT id, tenant_id, company_id, recipient_email
             FROM mailing_email_queue
             WHERE opt_out_token = :token
             LIMIT 1'
        );
        $statement->execute(['token' => $token]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            http_response_code(404);
            echo 'Link de descadastro não encontrado.';
            return;
        }

        $email = strtolower((string) $row['recipient_email']);
        $pdo->prepare(
            'INSERT INTO mailing_opt_outs
                (tenant_id, company_id, email_hash, email_masked, reason, source)
             VALUES
                (:tenant_id, :company_id, :email_hash, :email_masked, :reason, "recipient")
             ON DUPLICATE KEY UPDATE
                company_id = VALUES(company_id),
                reason = VALUES(reason),
                source = VALUES(source),
                opted_out_at = NOW()'
        )->execute([
            'tenant_id' => (int) $row['tenant_id'],
            'company_id' => $row['company_id'] !== null ? (int) $row['company_id'] : null,
            'email_hash' => hash('sha256', $email),
            'email_masked' => DataMasker::maskEmail($email),
            'reason' => 'Descadastro solicitado pelo link do e-mail.',
        ]);
        $pdo->prepare('UPDATE mailing_email_queue SET status = "opted_out" WHERE opt_out_token = :token AND status <> "sent"')
            ->execute(['token' => $token]);

        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Descadastro concluído</title>'
            . '<body style="font-family:Arial,sans-serif;padding:32px"><h1>Descadastro concluído</h1>'
            . '<p>Este e-mail foi removido das próximas campanhas digitais deste sindicato.</p></body>';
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
        return [
            'city_id' => $this->intQuery('city_id'),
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
            'exercise_year' => $this->intQuery('exercise_year'),
            'contribution_type_id' => $this->intQuery('contribution_type_id'),
            'paid_from' => $this->dateQuery('paid_from'),
            'paid_to' => $this->dateQuery('paid_to'),
        ];
    }

    private function emptyFilters(): array
    {
        return [
            'city_id' => 0,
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
            'exercise_year' => 0,
            'contribution_type_id' => 0,
            'paid_from' => '',
            'paid_to' => '',
        ];
    }

    private function recipientRows(int $tenantId, array $filters, int $limit): array
    {
        [$where, $params] = $this->whereClause($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                companies.id,
                companies.id_contador AS accountant_id,
                companies.razao_social,
                companies.nome_fantasia,
                companies.cnpj,
                companies.phone,
                companies.email_1,
                companies.email_2,
                companies.email_3,
                accountants.email AS accountant_general_email,
                COALESCE(
                    (SELECT ac.email FROM accountant_contacts ac
                     WHERE ac.accountant_id = companies.id_contador
                       AND ac.tenant_id = companies.tenant_id
                       AND ac.status = 1
                     ORDER BY ac.is_primary DESC, ac.id ASC LIMIT 1),
                    accountants.email
                ) AS accountant_email,
                (SELECT GROUP_CONCAT(ac.email ORDER BY ac.is_primary DESC, ac.id ASC SEPARATOR ',')
                 FROM accountant_contacts ac
                 WHERE ac.accountant_id = companies.id_contador
                   AND ac.tenant_id = companies.tenant_id
                   AND ac.status = 1
                   AND ac.email IS NOT NULL
                   AND ac.email <> '') AS accountant_contact_emails,
                companies.zip_code,
                companies.address,
                companies.number,
                companies.district,
                companies.complement,
                companies.registered_at,
                companies.status_repis,
                cities.name AS city_name,
                cities.uf AS city_uf,
                activities.cnae_code,
                activities.description AS activity_description,
                regimes.name AS regime_name,
                company_sizes.acronym AS company_size_acronym,
                accountants.name AS accountant_name
             FROM companies
             LEFT JOIN cities ON cities.id = companies.city_id AND cities.tenant_id = companies.tenant_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id AND activities.tenant_id = companies.tenant_id
             LEFT JOIN regimes ON regimes.id = companies.regime_id AND regimes.tenant_id = companies.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id AND company_sizes.tenant_id = companies.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id
             {$where}
             ORDER BY companies.razao_social ASC
             LIMIT {$limit}"
        );
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return array_map([$this, 'normalizeRecipient'], $rows);
    }

    private function isEmailEligible(int $tenantId, array $row): bool
    {
        $email = strtolower(trim((string) ($row['resolved_email'] ?? $row['email_1'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT 1 FROM mailing_opt_outs WHERE tenant_id = :tenant_id AND email_hash = :hash LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId, 'hash' => hash('sha256', $email)]);

        return !$statement->fetchColumn();
    }

    private function smtpSettings(int $tenantId): array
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

    private function mailingProcessLimit(int $tenantId): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT mailing_process_limit
             FROM tenant_smtp_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $limit = (int) ($statement->fetchColumn() ?: 20);

        return max(1, min(500, $limit));
    }

    private function mailingSettings(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT email_recipient, company_email_policy, accountant_email_policy, include_company_copy
             FROM tenant_mailing_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : [
            'email_recipient' => 'company',
            'company_email_policy' => 'email_1',
            'accountant_email_policy' => 'primary',
            'include_company_copy' => 0,
        ];
    }

    private function resolveMailingEmails(array $row, array $settings): array
    {
        return array_map(
            static fn (array $target): string => (string) $target['email'],
            $this->resolveMailingEmailTargets($row, $settings)
        );
    }

    private function resolveMailingEmailTargets(array $row, array $settings): array
    {
        $targets = [];
        if (($settings['email_recipient'] ?? 'company') === 'accountant') {
            foreach ($this->accountantEmails($row, (string) ($settings['accountant_email_policy'] ?? 'primary')) as $email) {
                $targets[] = ['email' => $email, 'source_group' => 'accountant'];
            }
            if (!empty($settings['include_company_copy'])) {
                foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
                    $targets[] = ['email' => $email, 'source_group' => 'company_copy'];
                }
            }
            if ($this->uniqueValidEmailTargets($targets) === []) {
                foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
                    $targets[] = ['email' => $email, 'source_group' => 'company'];
                }
            }

            return $this->uniqueValidEmailTargets($targets);
        }

        foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
            $targets[] = ['email' => $email, 'source_group' => 'company'];
        }

        return $this->uniqueValidEmailTargets($targets);
    }

    private function uniqueValidEmailTargets(array $targets): array
    {
        $result = [];
        foreach ($targets as $target) {
            $email = trim((string) ($target['email'] ?? ''));
            $key = mb_strtolower($email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !isset($result[$key])) {
                $result[$key] = [
                    'email' => $email,
                    'source_group' => (string) ($target['source_group'] ?? 'company'),
                ];
            }
        }

        return array_values($result);
    }

    /**
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     will_send: int,
     *     recipient_count: int,
     *     ignored_count: int,
     *     sendable_preview: array<int, array<string, mixed>>,
     *     ignored_preview: array<int, array<string, mixed>>
     * }
     */
    private function buildCampaignPreview(int $tenantId, array $filters, array $settings): array
    {
        $rawRows = $this->recipientRows($tenantId, $filters, self::LIMIT_EXPORT);
        $rows = [];
        $sendable = [];
        $ignored = [];
        $recipientCount = 0;

        foreach ($rawRows as $row) {
            $eligibleRecipients = [];
            $targets = $this->resolveMailingEmailTargets($row, $settings);
            $emails = array_map(static fn (array $target): string => (string) $target['email'], $targets);

            foreach ($targets as $target) {
                $email = (string) $target['email'];
                $candidate = $row;
                $candidate['resolved_email'] = $email;
                $candidate['resolved_source_group'] = (string) $target['source_group'];

                if (!$this->isEmailEligible($tenantId, $candidate)) {
                    continue;
                }

                $rows[] = $candidate;
                $eligibleRecipients[] = [
                    'email' => DataMasker::maskEmail($email),
                    'source_group' => (string) $target['source_group'],
                ];
                $recipientCount++;
            }

            if ($eligibleRecipients !== []) {
                $sendable[] = [
                    'company_id' => (int) $row['id'],
                    'accountant_id' => (int) ($row['accountant_id'] ?? 0),
                    'accountant' => (string) ($row['accountant_name'] ?? ''),
                    'contribuinte' => (string) ($row['razao_social'] ?? ''),
                    'cnpj' => DataMasker::maskDocument((string) ($row['cnpj'] ?? '')),
                    'cidade' => trim((string) ($row['city_name'] ?? '') . '/' . (string) ($row['city_uf'] ?? ''), '/'),
                    'recipients' => $eligibleRecipients,
                ];
                continue;
            }

            $ignored[] = [
                'company_id' => (int) $row['id'],
                'accountant_id' => (int) ($row['accountant_id'] ?? 0),
                'contribuinte' => (string) ($row['razao_social'] ?? ''),
                'cnpj' => DataMasker::maskDocument((string) ($row['cnpj'] ?? '')),
                'cidade' => trim((string) ($row['city_name'] ?? '') . '/' . (string) ($row['city_uf'] ?? ''), '/'),
                'reason' => $emails === []
                    ? $this->missingEmailReason($row, $settings)
                    : 'E-mail disponível está em opt-out ou sem consentimento válido.',
            ];
        }

        if (($settings['email_recipient'] ?? 'company') === 'accountant') {
            $rows = $this->groupCampaignRowsByRecipient($rows);
            $sendable = $this->groupCampaignPreviewByRecipient($sendable);
            $recipientCount = count($rows);
        }

        return [
            'rows' => $rows,
            'will_send' => count($sendable),
            'recipient_count' => $recipientCount,
            'ignored_count' => count($ignored),
            'sendable_preview' => $sendable,
            'ignored_preview' => $ignored,
        ];
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function groupCampaignRowsByRecipient(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $email = strtolower(trim((string) ($row['resolved_email'] ?? '')));
            if ($email === '') {
                continue;
            }

            $source = (string) ($row['resolved_source_group'] ?? 'company');
            $key = $source . '|' . $email;
            if (!isset($groups[$key])) {
                $recipientIsAccountant = $source === 'accountant';
                $base = $row;
                $base['campaign_company_id'] = $recipientIsAccountant ? null : (int) $row['id'];
                $base['campaign_recipient_name'] = $recipientIsAccountant
                    ? (string) (($row['accountant_name'] ?? '') ?: 'Escritório')
                    : (string) ($row['razao_social'] ?? '');
                if ($recipientIsAccountant) {
                    $base['razao_social'] = (string) $base['campaign_recipient_name'];
                    $base['nome_fantasia'] = '';
                    $base['cnpj'] = '';
                    $base['city_name'] = '';
                    $base['city_uf'] = '';
                }
                $base['campaign_company_count'] = 0;
                $base['campaign_companies'] = [];
                $base['campaign_recipient_source'] = $source;
                $groups[$key] = $base;
            }

            $companyId = (int) ($row['id'] ?? 0);
            if ($companyId > 0) {
                $groups[$key]['campaign_companies'][$companyId] = [
                    'name' => (string) ($row['razao_social'] ?? ''),
                    'document' => (string) ($row['cnpj'] ?? ''),
                    'city' => trim((string) ($row['city_name'] ?? '') . '/' . (string) ($row['city_uf'] ?? ''), '/'),
                ];
                $groups[$key]['campaign_company_count'] = count($groups[$key]['campaign_companies']);
            }
        }

        return array_values(array_map(static function (array $row): array {
            $row['campaign_companies'] = array_values($row['campaign_companies'] ?? []);
            return $row;
        }, $groups));
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function groupCampaignPreviewByRecipient(array $rows): array
    {
        $groups = [];
        $individual = [];
        foreach ($rows as $row) {
            foreach ($row['recipients'] ?? [] as $recipient) {
                $email = (string) ($recipient['email'] ?? '');
                if ($email === '') {
                    continue;
                }

                if (($recipient['source_group'] ?? '') !== 'accountant') {
                    $copy = $row;
                    $copy['recipients'] = [['email' => $email]];
                    unset($copy['accountant']);
                    $individual[] = $copy;
                    continue;
                }

                $key = mb_strtolower($email);
                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'company_id' => 0,
                        'accountant_id' => (int) ($row['accountant_id'] ?? 0),
                        'contribuinte' => (string) (($row['accountant'] ?? '') ?: 'Escritório'),
                        'cnpj' => '',
                        'cidade' => 'Carteira consolidada',
                        'recipients' => [['email' => $email]],
                        'company_count' => 0,
                        'companies' => [],
                    ];
                }

                $companyId = (int) ($row['company_id'] ?? 0);
                if ($companyId > 0 && !isset($groups[$key]['companies'][$companyId])) {
                    $groups[$key]['companies'][$companyId] = (string) ($row['contribuinte'] ?? '');
                    $groups[$key]['company_count'] = count($groups[$key]['companies']);
                }
            }
        }

        $grouped = array_values(array_map(static function (array $row): array {
            $count = (int) ($row['company_count'] ?? 0);
            $row['cidade'] = $count > 0 ? "{$count} contribuinte(s) vinculados" : (string) ($row['cidade'] ?? '');
            unset($row['companies'], $row['company_count']);
            return $row;
        }, $groups));

        return [...$grouped, ...$individual];
    }

    private function missingEmailReason(array $row, array $settings): string
    {
        if (($settings['email_recipient'] ?? 'company') === 'accountant') {
            if ((int) ($row['accountant_id'] ?? 0) <= 0) {
                return 'Contribuinte sem escritório vinculado para envio ao escritório.';
            }

            return 'Escritório sem e-mail válido conforme a política de envio.';
        }

        if ($this->uniqueValidEmails($this->accountantEmails($row, 'all')) !== []) {
            return 'Contribuinte sem e-mail válido pela política atual. O escritório possui e-mail, mas a Mala Direta está configurada para enviar ao contribuinte.';
        }

        return 'Contribuinte sem e-mail válido conforme a política de envio.';
    }

    private function companyEmails(array $row, string $policy): array
    {
        $fields = $policy === 'all' ? ['email_1', 'email_2', 'email_3'] : [$policy];
        return array_map(static fn (string $field): string => (string) ($row[$field] ?? ''), $fields);
    }

    private function accountantEmails(array $row, string $policy): array
    {
        $contacts = array_filter(array_map('trim', explode(',', (string) ($row['accountant_contact_emails'] ?? ''))));
        $general = trim((string) ($row['accountant_general_email'] ?? $row['accountant_email'] ?? ''));
        if ($policy === 'general') {
            return [$general];
        }
        if ($policy === 'all') {
            return [...$contacts, $general];
        }
        return [$contacts[0] ?? $general];
    }

    private function uniqueValidEmails(array $emails): array
    {
        $result = [];
        foreach ($emails as $email) {
            $email = trim((string) $email);
            $key = mb_strtolower($email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !isset($result[$key])) {
                $result[$key] = $email;
            }
        }
        return array_values($result);
    }

    private function fetchEmailTemplate(int $tenantId, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM mailing_email_templates
             WHERE tenant_id = :tenant_id AND id = :id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId, 'id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function campaignStoredFilters(array $filters, string $campaignMessage): array
    {
        $stored = $filters;
        $stored['_campaign_message_hash'] = $campaignMessage !== '' ? hash('sha256', $campaignMessage) : '';
        ksort($stored);

        return $stored;
    }

    private function pendingDuplicateCampaign(int $tenantId, int $templateId, array $storedFilters): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, status
             FROM mailing_email_campaigns
             WHERE tenant_id = :tenant_id
               AND template_id = :template_id
               AND filters_json = :filters_json
               AND status IN ("queued", "processing")
             ORDER BY id DESC
             LIMIT 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'template_id' => $templateId,
            'filters_json' => json_encode($storedFilters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function defaultEmailTemplateId(int $tenantId, int $userId): int
    {
        $this->ensureDefaultEmailTemplate($tenantId, $userId);
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id
             FROM mailing_email_templates
             WHERE tenant_id = :tenant_id AND status = 1
             ORDER BY is_default DESC, id ASC
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn();
    }

    private function ensureDefaultEmailTemplate(int $tenantId, int $userId): void
    {
        $pdo = Database::getInstance()->getConnection();
        $statement = $pdo->prepare('SELECT COUNT(*) FROM mailing_email_templates WHERE tenant_id = :tenant_id');
        $statement->execute(['tenant_id' => $tenantId]);
        if ((int) $statement->fetchColumn() > 0) {
            return;
        }

        $pdo->prepare(
            'INSERT INTO mailing_email_templates
                (tenant_id, name, subject, body_html, body_text, is_default, status, created_by, updated_by)
             VALUES
                (:tenant_id, "Comunicado padrão", "Comunicado do sindicato",
                 :body_html, :body_text, 1, 1, :created_by, :updated_by)'
        )->execute([
            'tenant_id' => $tenantId,
            'created_by' => $userId > 0 ? $userId : null,
            'updated_by' => $userId > 0 ? $userId : null,
            'body_html' => '<p>Olá, {contribuinte}.</p>{mensagem}<p>Atenciosamente,<br>{sindicato}</p><p><a href="{opt_out_url}">Não desejo mais receber estes e-mails</a></p>',
            'body_text' => "Olá, {contribuinte}.\n\n{mensagem}\n\nAtenciosamente,\n{sindicato}\n\nDescadastro: {opt_out_url}",
        ]);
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

    private function campaignBodyTemplate(string $template, string $campaignMessage): string
    {
        if ($campaignMessage === '' || str_contains($template, '{mensagem}')) {
            return $template;
        }

        return rtrim($template) . "\n\n{mensagem}";
    }

    private function campaignMessageForTemplate(string $message, bool $html): string
    {
        $message = trim($message);
        if ($message === '') {
            return '';
        }

        if (!$html) {
            return $message;
        }

        $escaped = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $paragraphs = preg_split('/\R{2,}/', $escaped) ?: [$escaped];

        return implode('', array_map(static function (string $paragraph): string {
            return '<p>' . nl2br(trim($paragraph), false) . '</p>';
        }, array_filter($paragraphs, static fn (string $paragraph): bool => trim($paragraph) !== '')));
    }

    private function mailContext(array $row, int $tenantId, string $token, string $campaignMessage = '', bool $html = false): array
    {
        $sender = $this->senderProfile($tenantId, $this->sessionUser());
        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
        $optOutPath = '/mala-direta/descadastro/?token=' . rawurlencode($token);
        $companies = is_array($row['campaign_companies'] ?? null) ? $row['campaign_companies'] : [];

        return [
            'contribuinte' => (string) ($row['razao_social'] ?? ''),
            'fantasia' => (string) ($row['nome_fantasia'] ?? ''),
            'cnpj' => (string) ($row['cnpj'] ?? ''),
            'cidade' => (string) ($row['city_name'] ?? ''),
            'uf' => (string) ($row['city_uf'] ?? ''),
            'escritorio' => (string) (($row['accountant_name'] ?? '') ?: ($row['campaign_recipient_name'] ?? '')),
            'quantidade_contribuintes' => (string) (int) ($row['campaign_company_count'] ?? ($companies !== [] ? count($companies) : 1)),
            'contribuintes_lista' => $this->campaignCompanyList($companies, $html),
            'sindicato' => (string) ($sender['name'] ?? 'Sindicato'),
            'opt_out_url' => ($baseUrl !== '' ? $baseUrl : '') . $optOutPath,
            'mensagem' => $this->campaignMessageForTemplate($campaignMessage, $html),
        ];
    }

    /** @param array<int, array<string, string>> $companies */
    private function campaignCompanyList(array $companies, bool $html): string
    {
        if ($companies === []) {
            return '';
        }

        $items = array_slice($companies, 0, 120);
        $remaining = count($companies) - count($items);
        if (!$html) {
            $lines = array_map(static function (array $company): string {
                $document = trim((string) ($company['document'] ?? ''));
                $city = trim((string) ($company['city'] ?? ''));
                return '- ' . trim((string) ($company['name'] ?? '') . ($document !== '' ? ' - ' . $document : '') . ($city !== '' ? ' - ' . $city : ''));
            }, $items);
            if ($remaining > 0) {
                $lines[] = "- Mais {$remaining} contribuinte(s).";
            }

            return implode("\n", $lines);
        }

        $htmlItems = array_map(static function (array $company): string {
            $label = trim((string) ($company['name'] ?? '') . (($company['document'] ?? '') !== '' ? ' - ' . (string) $company['document'] : '') . (($company['city'] ?? '') !== '' ? ' - ' . (string) $company['city'] : ''));
            return '<li>' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
        }, $items);
        if ($remaining > 0) {
            $htmlItems[] = '<li>Mais ' . $remaining . ' contribuinte(s).</li>';
        }

        return '<ul>' . implode('', $htmlItems) . '</ul>';
    }

    private function renderMailTemplate(string $template, array $context): string
    {
        foreach ($context as $key => $value) {
            $template = str_replace('{' . $key . '}', (string) $value, $template);
        }

        return $template;
    }

    private function emailLog(PDO $pdo, int $tenantId, ?int $campaignId, ?int $queueId, ?int $companyId, string $event, string $status, string $email, string $message): void
    {
        $pdo->prepare(
            'INSERT INTO mailing_email_logs
                (tenant_id, campaign_id, queue_id, company_id, event, status, recipient_email_masked, message)
             VALUES
                (:tenant_id, :campaign_id, :queue_id, :company_id, :event, :status, :recipient_email_masked, :message)'
        )->execute([
            'tenant_id' => $tenantId,
            'campaign_id' => $campaignId,
            'queue_id' => $queueId,
            'company_id' => $companyId,
            'event' => $event,
            'status' => $status,
            'recipient_email_masked' => DataMasker::maskEmail($email),
            'message' => mb_substr($message, 0, 255),
        ]);
    }

    /**
     * @return array{0:string,1:array<string,int|string>}
     */
    private function whereClause(int $tenantId, array $filters): array
    {
        $where = 'WHERE companies.tenant_id = :tenant_id
            AND companies.status = 1
            AND companies.direct_mail_enabled = 1';
        $params = ['tenant_id' => $tenantId];

        foreach ([
            'city_id' => 'companies.city_id',
            'activity_id' => 'companies.main_activity_id',
            'regime_id' => 'companies.regime_id',
            'company_size_id' => 'companies.company_size_id',
            'accountant_id' => 'companies.id_contador',
            'company_id' => 'companies.id',
        ] as $key => $column) {
            if ($filters[$key] > 0) {
                $where .= " AND {$column} = :{$key}";
                $params[$key] = $filters[$key];
            }
        }

        if (in_array($filters['status_repis'], ['0', '1'], true)) {
            $where .= ' AND companies.status_repis = :status_repis';
            $params['status_repis'] = (int) $filters['status_repis'];
        }

        if ($filters['registered_from'] !== '') {
            $where .= ' AND companies.registered_at >= :registered_from';
            $params['registered_from'] = $filters['registered_from'];
        }

        if ($filters['registered_to'] !== '') {
            $where .= ' AND companies.registered_at <= :registered_to';
            $params['registered_to'] = $filters['registered_to'];
        }

        if ((int) $filters['include_incomplete_address'] !== 1) {
            $where .= " AND COALESCE(companies.address, '') <> ''
                AND COALESCE(companies.number, '') <> ''
                AND COALESCE(companies.district, '') <> ''
                AND COALESCE(companies.zip_code, '') <> ''
                AND companies.city_id IS NOT NULL";
        }

        if ((int) $filters['paid_only'] === 1) {
            $where .= " AND EXISTS (
                SELECT 1
                FROM boletos paid_boletos
                WHERE paid_boletos.tenant_id = companies.tenant_id
                  AND paid_boletos.company_id = companies.id
                  AND paid_boletos.status IN ('paid', 'partial')
                  AND paid_boletos.paid_at IS NOT NULL";

            if ($filters['exercise_year'] > 0) {
                $where .= ' AND paid_boletos.exercise_year = :paid_exercise_year';
                $params['paid_exercise_year'] = $filters['exercise_year'];
            }

            if ($filters['contribution_type_id'] > 0) {
                $where .= ' AND paid_boletos.contribution_type_id = :paid_contribution_type_id';
                $params['paid_contribution_type_id'] = $filters['contribution_type_id'];
            }

            if ($filters['paid_from'] !== '') {
                $where .= ' AND paid_boletos.paid_at >= :paid_from';
                $params['paid_from'] = $filters['paid_from'];
            }

            if ($filters['paid_to'] !== '') {
                $where .= ' AND paid_boletos.paid_at <= :paid_to';
                $params['paid_to'] = $filters['paid_to'];
            }

            $where .= ')';
        }

        return [$where, $params];
    }

    private function normalizeRecipient(array $row): array
    {
        $row['address_complete'] = $this->hasCompleteAddress($row);
        $row['address_line'] = trim((string) ($row['address'] ?? '') . ', ' . (string) ($row['number'] ?? ''));
        $row['city_line'] = trim((string) ($row['city_name'] ?? '') . '/' . (string) ($row['city_uf'] ?? ''));

        return $row;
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

            return $row;
        }, $rows);
    }

    private function hasCompleteAddress(array $row): bool
    {
        foreach (['address', 'number', 'district', 'zip_code', 'city_name', 'city_uf'] as $field) {
            if (trim((string) ($row[$field] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    private function cards(array $rows): array
    {
        $complete = 0;
        $email = 0;

        foreach ($rows as $row) {
            if (!empty($row['address_complete'])) {
                $complete++;
            }

            if (trim((string) ($row['email_1'] ?? '')) !== '') {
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

    private function labelsHtml(array $rows, array $user, array $cards, array $template, array $sender): string
    {
        $isSheet = ($template['template_type'] ?? 'adhesive') === 'adhesive';
        $columns = max(1, (int) ($template['columns_count'] ?? 2));
        $rowsCount = max(1, (int) ($template['rows_count'] ?? 5));
        $perPage = $isSheet ? $columns * $rowsCount : 1;
        $orientation = (string) ($template['orientation'] ?? 'portrait');
        $paper = strtoupper((string) ($template['paper_size'] ?? 'A4'));
        $pageSize = $paper . ($orientation === 'landscape' ? ' landscape' : '');
        $margin = $this->mm($template['margin_top_mm'] ?? 12) . ' ' . $this->mm($template['margin_right_mm'] ?? 10) . ' ' . $this->mm($template['margin_bottom_mm'] ?? 12) . ' ' . $this->mm($template['margin_left_mm'] ?? 10);
        $extraText = trim((string) ($template['extra_text'] ?? ''));
        $showSender = (int) ($template['show_sender'] ?? 0) === 1;
        $showDocument = (int) ($template['show_document'] ?? 0) === 1;
        $showContact = (int) ($template['show_contact'] ?? 0) === 1;
        $showContribution = (int) ($template['show_contribution_info'] ?? 0) === 1;
        $uppercaseName = (int) ($template['uppercase_name'] ?? 1) === 1;

        ob_start();
        ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Etiquetas de Mala Direta</title>
    <style>
        @page { size: <?= $this->e($pageSize) ?>; margin: 0; }
        * { box-sizing: border-box; }
        body { font-family: Arial, sans-serif; color: #111827; margin: 0; }
        .toolbar { padding: 12px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; }
        .toolbar button { background: #F97316; color: #fff; border: 0; padding: 8px 12px; border-radius: 4px; cursor: pointer; }
        .print-hint { color: #6b7280; font-size: 11px; margin-left: 12px; }
        .sheet { display: grid; grid-template-columns: repeat(<?= $columns ?>, <?= $this->e($this->mm($template['label_width_mm'] ?? 92)) ?>); grid-auto-rows: <?= $this->e($this->mm($template['label_height_mm'] ?? 52)) ?>; gap: <?= $this->e($this->mm($template['gap_y_mm'] ?? 2)) ?> <?= $this->e($this->mm($template['gap_x_mm'] ?? 4)) ?>; min-height: 100vh; page-break-after: always; padding: <?= $this->e($margin) ?>; }
        .envelope-sheet { min-height: 100vh; page-break-after: always; padding: <?= $this->e($margin) ?>; position: relative; }
        .label { border: 1px dashed #d1d5db; padding: 7mm 6mm; overflow: hidden; font-size: <?= $this->e($this->pt($template['font_size_pt'] ?? 9)) ?>; line-height: 1.25; }
        .envelope-label { border: 0; height: 100%; padding: 0; font-size: <?= $this->e($this->pt($template['font_size_pt'] ?? 11)) ?>; }
        .sender { position: absolute; top: <?= $this->e($this->mm($template['margin_top_mm'] ?? 12)) ?>; left: <?= $this->e($this->mm($template['margin_left_mm'] ?? 10)) ?>; max-width: 82mm; font-size: .85em; line-height: 1.25; }
        .recipient { <?= $isSheet ? '' : 'position:absolute; left:45%; top:44%; transform:translate(-15%, -15%); min-width:95mm;' ?> }
        .name { font-weight: 700; font-size: 1.1em; margin-bottom: 4px; <?= $uppercaseName ? 'text-transform: uppercase;' : '' ?> }
        .pending { color: #b45309; font-weight: 700; margin-top: 4px; }
        .muted { color: #6b7280; font-size: 10px; }
        .extra { margin-top: 4px; font-size: .9em; }
        @media print {
            .toolbar { display: none; }
            .label { border-color: transparent; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong>Etiquetas de Mala Direta</strong>
            <span class="muted"><?= $this->e((string) ($template['name'] ?? 'Modelo')) ?> · <?= count($rows) ?> destinatários · <?= (int) $cards['address_incomplete'] ?> pendências</span>
            <span class="print-hint">Para impressão limpa, desative "Cabeçalhos e rodapés" nas opções do navegador.</span>
        </div>
        <button type="button" onclick="window.print()">Imprimir</button>
    </div>
    <?php foreach (array_chunk($rows, $perPage) as $pageRows): ?>
        <section class="<?= $isSheet ? 'sheet' : 'envelope-sheet' ?>">
            <?php foreach ($pageRows as $row): ?>
                <article class="label <?= $isSheet ? '' : 'envelope-label' ?>">
                    <?php if ($showSender): ?>
                        <div class="sender">
                            <strong>Remetente</strong><br>
                            <?= $this->e((string) ($sender['name'] ?? '')) ?><br>
                            <?= $this->e((string) ($sender['address_line'] ?? '')) ?><br>
                            <?= $this->e((string) ($sender['city_line'] ?? '')) ?><?= ($sender['zip_code'] ?? '') !== '' ? ' · CEP ' . $this->e((string) $sender['zip_code']) : '' ?>
                            <?php if ($showContact && ($sender['contact_line'] ?? '') !== ''): ?><br><?= $this->e((string) $sender['contact_line']) ?><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="recipient">
                        <div class="name"><?= $this->e((string) $row['razao_social']) ?></div>
                        <?php if ($showDocument): ?><div><?= $this->e((string) ($row['cnpj'] ?? '')) ?></div><?php endif; ?>
                        <div><?= $this->e((string) $row['address_line']) ?></div>
                        <?php if ((string) ($row['complement'] ?? '') !== ''): ?>
                            <div><?= $this->e((string) $row['complement']) ?></div>
                        <?php endif; ?>
                        <div><?= $this->e((string) ($row['district'] ?? '')) ?></div>
                        <div><?= $this->e((string) $row['city_line']) ?> · CEP <?= $this->e((string) ($row['zip_code'] ?? '')) ?></div>
                        <?php if ($showContact && ((string) ($row['phone'] ?? '') !== '' || (string) ($row['email_1'] ?? '') !== '')): ?>
                            <div class="muted"><?= $this->e(trim((string) ($row['phone'] ?? '') . ' ' . (string) ($row['email_1'] ?? ''))) ?></div>
                        <?php endif; ?>
                        <?php if ($showContribution): ?>
                            <div class="extra"><?= $this->e($this->contributionInfoLine()) ?></div>
                        <?php endif; ?>
                        <?php if ($extraText !== ''): ?><div class="extra"><?= $this->e($extraText) ?></div><?php endif; ?>
                        <?php if (empty($row['address_complete'])): ?>
                            <div class="pending">Endereço incompleto</div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php for ($i = count($pageRows); $isSheet && $i < $perPage; $i++): ?>
                <article class="label"></article>
            <?php endfor; ?>
        </section>
    <?php endforeach; ?>
</body>
</html>
        <?php
        return (string) ob_get_clean();
    }

    /** @return array<int, array<string, mixed>> */
    private function labelTemplates(int $tenantId, bool $activeOnly = true): array
    {
        $this->ensureDefaultTemplates($tenantId);
        $where = 'WHERE tenant_id = :tenant_id';
        if ($activeOnly) {
            $where .= ' AND status = 1';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT *
             FROM mailing_label_templates
             {$where}
             ORDER BY is_default DESC, status DESC, name ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return array_map([$this, 'numericTemplate'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function labelTemplateForPrint(int $tenantId, int $templateId): array
    {
        $this->ensureDefaultTemplates($tenantId);
        $template = $templateId > 0 ? $this->fetchTemplate($tenantId, $templateId, true) : null;
        if ($template !== null) {
            return $this->numericTemplate($template);
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM mailing_label_templates
             WHERE tenant_id = :tenant_id AND status = 1
             ORDER BY is_default DESC, id ASC
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $this->numericTemplate($row !== false ? $row : $this->fallbackTemplate($tenantId));
    }

    private function fetchTemplate(int $tenantId, int $id, bool $activeOnly = false): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $where = 'id = :id AND tenant_id = :tenant_id';
        if ($activeOnly) {
            $where .= ' AND status = 1';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT * FROM mailing_label_templates WHERE {$where} LIMIT 1"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function ensureDefaultTemplates(int $tenantId): void
    {
        $pdo = Database::getInstance()->getConnection();
        $statement = $pdo->prepare('SELECT COUNT(*) FROM mailing_label_templates WHERE tenant_id = :tenant_id');
        $statement->execute(['tenant_id' => $tenantId]);
        if ((int) $statement->fetchColumn() > 0) {
            return;
        }

        $insert = $pdo->prepare(
            'INSERT INTO mailing_label_templates
                (tenant_id, name, template_type, paper_size, orientation, columns_count, rows_count,
                 margin_top_mm, margin_right_mm, margin_bottom_mm, margin_left_mm,
                 label_width_mm, label_height_mm, gap_x_mm, gap_y_mm, font_size_pt,
                 show_sender, show_document, show_contact, show_contribution_info,
                 uppercase_name, extra_text, is_default, status)
             VALUES
                (:tenant_id, :name, :template_type, :paper_size, :orientation, :columns_count, :rows_count,
                 :margin_top_mm, :margin_right_mm, :margin_bottom_mm, :margin_left_mm,
                 :label_width_mm, :label_height_mm, :gap_x_mm, :gap_y_mm, :font_size_pt,
                 :show_sender, :show_document, :show_contact, :show_contribution_info,
                 :uppercase_name, :extra_text, :is_default, 1)'
        );

        foreach ($this->defaultTemplateRows($tenantId) as $template) {
            $insert->execute($template);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function defaultTemplateRows(int $tenantId): array
    {
        return [
            [
                'tenant_id' => $tenantId,
                'name' => 'A4 2x5 - Destinatário',
                'template_type' => 'adhesive',
                'paper_size' => 'A4',
                'orientation' => 'portrait',
                'columns_count' => 2,
                'rows_count' => 5,
                'margin_top_mm' => 12,
                'margin_right_mm' => 10,
                'margin_bottom_mm' => 12,
                'margin_left_mm' => 10,
                'label_width_mm' => 92,
                'label_height_mm' => 52,
                'gap_x_mm' => 4,
                'gap_y_mm' => 2,
                'font_size_pt' => 9,
                'show_sender' => 0,
                'show_document' => 0,
                'show_contact' => 0,
                'show_contribution_info' => 0,
                'uppercase_name' => 1,
                'extra_text' => null,
                'is_default' => 1,
            ],
            [
                'tenant_id' => $tenantId,
                'name' => 'A4 3x8 - Destinatário',
                'template_type' => 'adhesive',
                'paper_size' => 'A4',
                'orientation' => 'portrait',
                'columns_count' => 3,
                'rows_count' => 8,
                'margin_top_mm' => 10,
                'margin_right_mm' => 7,
                'margin_bottom_mm' => 10,
                'margin_left_mm' => 7,
                'label_width_mm' => 63,
                'label_height_mm' => 33,
                'gap_x_mm' => 2,
                'gap_y_mm' => 1.5,
                'font_size_pt' => 7.5,
                'show_sender' => 0,
                'show_document' => 0,
                'show_contact' => 0,
                'show_contribution_info' => 0,
                'uppercase_name' => 1,
                'extra_text' => null,
                'is_default' => 0,
            ],
            [
                'tenant_id' => $tenantId,
                'name' => 'Envelope - Remetente e Destinatário',
                'template_type' => 'envelope',
                'paper_size' => 'A4',
                'orientation' => 'landscape',
                'columns_count' => 1,
                'rows_count' => 1,
                'margin_top_mm' => 15,
                'margin_right_mm' => 15,
                'margin_bottom_mm' => 15,
                'margin_left_mm' => 15,
                'label_width_mm' => 260,
                'label_height_mm' => 180,
                'gap_x_mm' => 0,
                'gap_y_mm' => 0,
                'font_size_pt' => 11,
                'show_sender' => 1,
                'show_document' => 0,
                'show_contact' => 0,
                'show_contribution_info' => 0,
                'uppercase_name' => 1,
                'extra_text' => null,
                'is_default' => 0,
            ],
        ];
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

    private function clearDefaultTemplates(int $tenantId, PDO $pdo): void
    {
        $pdo->prepare('UPDATE mailing_label_templates SET is_default = 0 WHERE tenant_id = :tenant_id')
            ->execute(['tenant_id' => $tenantId]);
    }

    private function fallbackTemplate(int $tenantId): array
    {
        return $this->defaultTemplateRows($tenantId)[0] + ['id' => 0, 'status' => 1];
    }

    private function numericTemplate(array $template): array
    {
        foreach ([
            'id', 'tenant_id', 'columns_count', 'rows_count', 'show_sender', 'show_document',
            'show_contact', 'show_contribution_info', 'uppercase_name', 'is_default', 'status',
        ] as $key) {
            if (array_key_exists($key, $template)) {
                $template[$key] = (int) $template[$key];
            }
        }

        foreach ([
            'margin_top_mm', 'margin_right_mm', 'margin_bottom_mm', 'margin_left_mm',
            'label_width_mm', 'label_height_mm', 'gap_x_mm', 'gap_y_mm', 'font_size_pt',
        ] as $key) {
            if (array_key_exists($key, $template)) {
                $template[$key] = (float) $template[$key];
            }
        }

        return $template;
    }

    private function senderProfile(int $tenantId, array $user): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT name, cnpj, address, address_number, address_complement, district, city, state, zip_code, phone, contribution_email, email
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

    private function sortLabelRows(array $rows): array
    {
        $colName = mb_strtolower(trim($this->stringQuery('sort_col_name')), 'UTF-8');
        $dir = $this->stringQuery('sort_dir') === 'desc' ? 'desc' : 'asc';

        if ($colName === '') {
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

    private function mm(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') . 'mm';
    }

    private function pt(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') . 'pt';
    }

    private function options(string $table, string $labelColumn, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, {$labelColumn} AS label FROM {$table} WHERE tenant_id = :tenant_id ORDER BY {$labelColumn} ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function cityOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(name, '/', uf) AS label FROM cities WHERE tenant_id = :tenant_id ORDER BY name ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function activityOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(cnae_code, ' - ', description) AS label FROM activities WHERE tenant_id = :tenant_id ORDER BY cnae_code ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function sizeOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(acronym, ' - ', name) AS label FROM company_sizes WHERE tenant_id = :tenant_id ORDER BY acronym ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function companyOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(razao_social, ' - ', cnpj) AS label
             FROM companies
             WHERE tenant_id = :tenant_id AND status = 1 AND direct_mail_enabled = 1
             ORDER BY razao_social ASC
             LIMIT 10000"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function years(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT DISTINCT exercise_year FROM boletos WHERE tenant_id = :tenant_id ORDER BY exercise_year DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $years = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
        $current = (int) date('Y');

        return array_values(array_unique([$current, ...$years]));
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
