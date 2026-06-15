<?php

declare(strict_types=1);

namespace App\Security;

use RuntimeException;

final class CredentialService
{
    private const CIPHER = 'AES-256-CBC';
    private const IV_LENGTH = 16;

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
        $iv = random_bytes(self::IV_LENGTH);
        $encrypted = openssl_encrypt($plain, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv);

        if ($encrypted === false) {
            throw new RuntimeException('Falha ao criptografar credencial.');
        }

        return base64_encode($iv . $encrypted);
    }

    public function decrypt(string $enc): string
    {
        $raw = base64_decode($enc, true);

        if ($raw === false || strlen($raw) <= self::IV_LENGTH) {
            throw new RuntimeException('Credencial criptografada inválida.');
        }

        $iv = substr($raw, 0, self::IV_LENGTH);
        $ciphertext = substr($raw, self::IV_LENGTH);
        $plain = openssl_decrypt($ciphertext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv);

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
