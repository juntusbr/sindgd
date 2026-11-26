<?php

declare(strict_types=1);

namespace App\Security;

use RuntimeException;

final class CredentialService
{
    private const GCM_CIPHER = 'AES-256-GCM';
    private const GCM_NONCE_LENGTH = 12;
    private const GCM_TAG_LENGTH = 16;

    private const LEGACY_CBC_CIPHER = 'AES-256-CBC';
    private const LEGACY_CBC_IV_LENGTH = 16;

    private string $key;

    public function __construct()
    {
        $raw = (string) getenv('APP_ENCRYPTION_KEY');

        if ($raw === '') {
            throw new RuntimeException('APP_ENCRYPTION_KEY não configurada no servidor.');
        }

        // Derivar chave de 32 bytes a partir do valor configurado
        $this->key = hash('sha256', $raw, true);
    }

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(self::GCM_NONCE_LENGTH);
        $tag = '';
        $encrypted = openssl_encrypt($plain, self::GCM_CIPHER, $this->key, OPENSSL_RAW_DATA, $nonce, $tag);

        if ($encrypted === false) {
            throw new RuntimeException('Falha ao criptografar credencial.');
        }

        return base64_encode($nonce . $tag . $encrypted);
    }

    /**
     * Descriptografa credenciais no formato atual (AES-256-GCM). Se a autenticação GCM
     * falhar, tenta o formato legado (AES-256-CBC sem tag) para manter compatibilidade
     * com credenciais gravadas antes da migração — elas são regravadas em GCM na
     * próxima vez que forem salvas.
     */
    public function decrypt(string $enc): string
    {
        $raw = base64_decode($enc, true);

        if ($raw === false || $raw === '') {
            throw new RuntimeException('Credencial criptografada inválida.');
        }

        $gcmPlain = $this->tryDecryptGcm($raw);

        if ($gcmPlain !== null) {
            return $gcmPlain;
        }

        return $this->decryptLegacyCbc($raw);
    }

    private function tryDecryptGcm(string $raw): ?string
    {
        $headerLength = self::GCM_NONCE_LENGTH + self::GCM_TAG_LENGTH;

        if (strlen($raw) <= $headerLength) {
            return null;
        }

        $nonce = substr($raw, 0, self::GCM_NONCE_LENGTH);
        $tag = substr($raw, self::GCM_NONCE_LENGTH, self::GCM_TAG_LENGTH);
        $ciphertext = substr($raw, $headerLength);

        $plain = @openssl_decrypt($ciphertext, self::GCM_CIPHER, $this->key, OPENSSL_RAW_DATA, $nonce, $tag);

        return $plain === false ? null : $plain;
    }

    private function decryptLegacyCbc(string $raw): string
    {
        if (strlen($raw) <= self::LEGACY_CBC_IV_LENGTH) {
            throw new RuntimeException('Credencial criptografada inválida.');
        }

        $iv = substr($raw, 0, self::LEGACY_CBC_IV_LENGTH);
        $ciphertext = substr($raw, self::LEGACY_CBC_IV_LENGTH);
        $plain = openssl_decrypt($ciphertext, self::LEGACY_CBC_CIPHER, $this->key, OPENSSL_RAW_DATA, $iv);

        if ($plain === false) {
            throw new RuntimeException('Falha ao descriptografar credencial.');
        }

        return $plain;
    }

    /**
     * Substitui CPF/CNPJ por *** em arrays antes de salvar em logs.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function maskSensitive(array $payload): array
    {
        return DataMasker::maskArray($payload, true);
    }
}
