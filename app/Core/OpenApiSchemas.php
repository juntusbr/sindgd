<?php

declare(strict_types=1);

namespace App\Core;

use OpenApi\Attributes as OA;

// Schemas OpenAPI reutilizáveis. Referencie com: ref: '#/components/schemas/NomeDoSchema'

// ── Envelopes de resposta ─────────────────────────────────────────────────────

#[OA\Schema(
    schema: 'ApiResponse',
    description: 'Envelope padrão de resposta bem-sucedida.',
    required: ['success', 'data', 'message'],
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: true),
        new OA\Property(property: 'data',    type: 'object',  nullable: true),
        new OA\Property(property: 'message', type: 'string',  example: 'Operação concluída.'),
    ]
)]
#[OA\Schema(
    schema: 'ErrorResponse',
    description: 'Envelope padrão de resposta de erro (4xx / 5xx).',
    required: ['success', 'data', 'message'],
    properties: [
        new OA\Property(property: 'success', type: 'boolean', example: false),
        new OA\Property(property: 'data',    type: 'object',  nullable: true),
        new OA\Property(property: 'message', type: 'string',  example: 'Mensagem de erro.'),
    ]
)]

// ── Entidades comuns ──────────────────────────────────────────────────────────

#[OA\Schema(
    schema: 'UserSummary',
    description: 'Usuário resumido.',
    properties: [
        new OA\Property(property: 'id',        type: 'integer', example: 1),
        new OA\Property(property: 'tenant_id', type: 'integer', nullable: true, example: 5),
        new OA\Property(property: 'name',      type: 'string',  example: 'João Silva'),
        new OA\Property(property: 'email',     type: 'string',  format: 'email', example: 'joao@sindicato.org.br'),
        new OA\Property(
            property: 'role',
            type: 'string',
            enum: ['super_admin', 'admin_sindicato', 'operador_sindicato'],
            example: 'admin_sindicato'
        ),
        new OA\Property(property: 'status',     type: 'integer', enum: [0, 1], example: 1),
        new OA\Property(
            property: 'credential_state',
            type: 'string',
            enum: ['pending_invitation', 'expired_invitation', 'active', 'inactive'],
            example: 'active'
        ),
        new OA\Property(property: 'invitation_pending', type: 'boolean', example: false),
        new OA\Property(property: 'invitation_expires_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string',  format: 'date-time', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'ContribuinteSummary',
    description: 'Contribuinte (empresa) resumido.',
    properties: [
        new OA\Property(property: 'id',            type: 'integer', example: 1),
        new OA\Property(property: 'cnpj',           type: 'string',  example: '12.345.678/0001-90'),
        new OA\Property(property: 'razao_social',   type: 'string',  example: 'EMPRESA LTDA'),
        new OA\Property(property: 'nome_fantasia',  type: 'string',  nullable: true),
        new OA\Property(property: 'status',         type: 'integer', enum: [0, 1], example: 1),
        new OA\Property(property: 'cidade',         type: 'string',  example: 'São Paulo/SP'),
        new OA\Property(property: 'regime_apuracao',type: 'string',  nullable: true, example: 'Lucro Real'),
        new OA\Property(property: 'porte',          type: 'string',  nullable: true, example: 'ME - Micro Empresa'),
        new OA\Property(property: 'email_1',        type: 'string',  format: 'email', nullable: true),
        new OA\Property(property: 'capital_social', type: 'number',  format: 'float', nullable: true),
        new OA\Property(property: 'registered_at',  type: 'string',  format: 'date', nullable: true),
        new OA\Property(property: 'cancelled_at',   type: 'string',  format: 'date', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'BoletoSummary',
    description: 'Boleto resumido.',
    properties: [
        new OA\Property(property: 'id',               type: 'integer', example: 1),
        new OA\Property(property: 'protocol',          type: 'string',  example: '2024000001'),
        new OA\Property(property: 'nosso_numero',      type: 'string',  nullable: true, example: '14000000000000001'),
        new OA\Property(property: 'exercise_year',     type: 'integer', example: 2024),
        new OA\Property(property: 'due_date',          type: 'string',  format: 'date', example: '2024-12-31'),
        new OA\Property(property: 'amount_original',   type: 'number',  format: 'float', example: 5000.00),
        new OA\Property(property: 'amount_paid',       type: 'number',  format: 'float', example: 0.00),
        new OA\Property(property: 'fine_amount',       type: 'number',  format: 'float', example: 0.00),
        new OA\Property(property: 'interest_amount',   type: 'number',  format: 'float', example: 0.00),
        new OA\Property(property: 'total_due_amount',  type: 'number',  format: 'float', example: 5000.00),
        new OA\Property(property: 'days_late',         type: 'integer', example: 0),
        new OA\Property(
            property: 'status',
            type: 'string',
            enum: ['open', 'paid', 'partial', 'cancelled', 'voided'],
            example: 'open'
        ),
        new OA\Property(property: 'paid_at',           type: 'string',  format: 'date-time', nullable: true),
        new OA\Property(property: 'payment_source',    type: 'string',  nullable: true, example: 'PIX'),
        new OA\Property(property: 'bank_registered',   type: 'boolean', example: false),
        new OA\Property(property: 'bolepix_enabled',   type: 'boolean', example: false),
        new OA\Property(property: 'pix_status',        type: 'string',  nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'EscritorioSummary',
    description: 'Escritório de contabilidade resumido.',
    properties: [
        new OA\Property(property: 'id',           type: 'integer', example: 1),
        new OA\Property(property: 'name',          type: 'string',  example: 'Escritório Alfa'),
        new OA\Property(property: 'cnpj',          type: 'string',  nullable: true, example: '12.345.678/0001-90'),
        new OA\Property(property: 'email',         type: 'string',  format: 'email', nullable: true),
        new OA\Property(property: 'contact_name',  type: 'string',  nullable: true),
        new OA\Property(property: 'status',        type: 'integer', enum: [0, 1], example: 1),
        new OA\Property(property: 'company_count', type: 'integer', example: 12),
    ]
)]
#[OA\Schema(
    schema: 'ChangesFeedItem',
    description: 'Item de sincronização incremental para o sistema externo de certificados (contribuinte ou escritório).',
    properties: [
        new OA\Property(property: 'external_code', type: 'string', nullable: true, example: '1042'),
        new OA\Property(property: 'document',       type: 'string', nullable: true, description: 'CNPJ completo, sem máscara, para contribuinte (dado público). Ausente para escritório — não é enviado.', example: '12.345.678/0001-90'),
        new OA\Property(property: 'name',           type: 'string', example: 'EMPRESA LTDA'),
        new OA\Property(property: 'status',         type: 'integer', enum: [0, 1], example: 1),
        new OA\Property(property: 'cancellation_reason', type: 'string', nullable: true, description: 'Motivo de inativação, só para contribuinte.', example: 'Encerramento das atividades'),
        new OA\Property(property: 'cancelled_at',   type: 'string', format: 'date-time', nullable: true, description: 'Data/hora da inativação, só para contribuinte.'),
        new OA\Property(property: 'updated_at',     type: 'string', format: 'date-time', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'CertificateDetailItem',
    description: 'Detalhe cadastral pontual retornado para o sistema externo de certificados.',
    properties: [
        new OA\Property(property: 'external_code', type: 'string', nullable: true, example: '1042'),
        new OA\Property(property: 'name',          type: 'string', example: 'EMPRESA LTDA'),
        new OA\Property(property: 'document',      type: 'string', nullable: true, description: 'CNPJ completo, sem máscara, para contribuinte (dado público). Ausente para escritório — não é enviado.', example: '12.345.678/0001-90'),
        new OA\Property(property: 'email',         type: 'string', nullable: true, example: 'contato@empresa.com.br'),
        new OA\Property(property: 'city',          type: 'string', nullable: true, example: 'Araraquara'),
        new OA\Property(property: 'uf',            type: 'string', nullable: true, example: 'SP'),
        new OA\Property(
            property: 'accountant',
            nullable: true,
            properties: [
                new OA\Property(property: 'external_code', type: 'string', nullable: true, example: '18'),
                new OA\Property(property: 'name', type: 'string', example: 'ESCRITORIO BENE CONTABILIDADE S/C'),
            ],
            type: 'object'
        ),
        new OA\Property(property: 'status',     type: 'integer', enum: [0, 1], example: 1),
        new OA\Property(property: 'cancellation_reason', type: 'string', nullable: true, description: 'Motivo de inativação, só para contribuinte.', example: 'Encerramento das atividades'),
        new OA\Property(property: 'cancelled_at', type: 'string', format: 'date-time', nullable: true, description: 'Data/hora da inativação, só para contribuinte.'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'BankAccountSummary',
    description: 'Conta bancária resumida.',
    properties: [
        new OA\Property(property: 'id',                  type: 'integer', example: 1),
        new OA\Property(property: 'bank_code_febraban',  type: 'string',  example: '756'),
        new OA\Property(property: 'bank_name',           type: 'string',  example: 'Sicoob'),
        new OA\Property(property: 'branch_code',         type: 'string',  example: '1234'),
        new OA\Property(property: 'account_number',      type: 'string',  example: '567890'),
        new OA\Property(property: 'account_digit',       type: 'string',  nullable: true),
        new OA\Property(property: 'wallet_code',         type: 'string',  nullable: true),
        new OA\Property(property: 'status',              type: 'integer', enum: [0, 1]),
    ]
)]
class OpenApiSchemas {}
