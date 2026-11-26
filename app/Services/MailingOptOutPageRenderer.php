<?php

declare(strict_types=1);

namespace App\Services;

final class MailingOptOutPageRenderer
{
    /** @param array<string, mixed> $result */
    public function render(array $result): string
    {
        $title = (string) ($result['title'] ?? 'Descadastro');
        $message = (string) ($result['message'] ?? '');
        $detail = (string) ($result['detail'] ?? '');
        $privacyUrl = (string) ($result['privacy_url'] ?? '');

        return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $this->e($title) . '</title>'
            . '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta20/dist/css/tabler.min.css">'
            . '</head><body style="background:#f6f8fb"><main class="container py-5"><div class="container-tight">'
            . '<div class="card"><div class="card-body p-4 text-center">'
            . '<h1 class="h2">' . $this->e($title) . '</h1>'
            . ($message !== '' ? '<p class="text-muted">' . $this->e($message) . '</p>' : '')
            . ($detail !== '' ? '<p class="text-muted small mb-4">' . $this->e($detail) . '</p>' : '')
            . ($privacyUrl !== '' ? '<a class="btn btn-primary" href="' . $this->e($privacyUrl) . '">Ver aviso de privacidade</a>' : '')
            . '</div></div></div></main></body></html>';
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
