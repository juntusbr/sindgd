<?php

/**
 * Smoke test do MailingLabelHtmlRenderer extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_mailing_label_html_renderer.php
 *
 * O teste não acessa banco. Ele valida a renderização mínima das etiquetas
 * com remetente, destinatário, contexto de contribuição e aviso de endereço.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php nao encontrado.\n");
    exit(1);
}
require $autoload;

use App\Services\MailingLabelHtmlRenderer;

function pass(string $message): void
{
    echo '[PASS] ' . $message . PHP_EOL;
}

function fail(string $message): never
{
    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

function assertContains(string $needle, string $haystack, string $message): void
{
    if (!str_contains($haystack, $needle)) {
        fail($message);
    }

    pass($message);
}

$renderer = new MailingLabelHtmlRenderer();
$html = $renderer->render(
    [
        [
            'razao_social' => 'Empresa Smoke LTDA',
            'cnpj' => '12.***.***/0001-**',
            'address_line' => 'Rua de Teste, 123',
            'complement' => 'Sala 5',
            'district' => 'Centro',
            'city_line' => 'Araraquara/SP',
            'zip_code' => '14800-000',
            'phone' => '(16) ****-0000',
            'email_1' => 'cont***@teste.com.br',
            'address_complete' => true,
        ],
        [
            'razao_social' => 'Empresa Sem Endereco',
            'cnpj' => '',
            'address_line' => '',
            'district' => '',
            'city_line' => 'Araraquara/SP',
            'zip_code' => '',
            'address_complete' => false,
        ],
    ],
    ['address_incomplete' => 1],
    [
        'name' => 'A4 2x5 Smoke',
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
        'show_sender' => 1,
        'show_document' => 1,
        'show_contact' => 1,
        'show_contribution_info' => 1,
        'uppercase_name' => 1,
        'extra_text' => 'Entrega via sindicato',
    ],
    [
        'name' => 'Sindicato Smoke',
        'address_line' => 'Av. Smoke, 100',
        'city_line' => 'Araraquara/SP',
        'zip_code' => '14800-001',
        'contact_line' => 'contribuicoes@smoke.test',
    ],
    'Exercício 2026 · Contribuição selecionada'
);

assertContains('<title>Etiquetas de Mala Direta</title>', $html, 'HTML possui titulo da impressão');
assertContains('@page { size: A4;', $html, 'HTML define tamanho de página A4');
assertContains('Empresa Smoke LTDA', $html, 'HTML inclui destinatário');
assertContains('Sindicato Smoke', $html, 'HTML inclui remetente quando configurado');
assertContains('Exercício 2026 · Contribuição selecionada', $html, 'HTML inclui contexto da contribuição');
assertContains('Endereço incompleto', $html, 'HTML sinaliza endereço incompleto');
assertContains('Entrega via sindicato', $html, 'HTML inclui texto extra do modelo');

echo PHP_EOL . 'Smoke test do renderer de etiquetas concluido.' . PHP_EOL;
