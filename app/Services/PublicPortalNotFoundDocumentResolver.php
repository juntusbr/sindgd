<?php

declare(strict_types=1);

namespace App\Services;

use App\Security\CredentialService;
use App\Support\Cnpj;
use RuntimeException;

/**
 * Recupera CNPJ integral de consultas 404 do portal: descriptografa `document_enc` ou,
 * para logs antigos, confere o HMAC com candidatos numéricos (matriz 0001 e demais filiais).
 */
final class PublicPortalNotFoundDocumentResolver
{
    private const MATRIZ_FILIAL = '0001';

    private ?CredentialService $credentials = null;

    public function resolve(
        ?string $documentEnc,
        ?string $documentHash,
        string $documentMasked,
        int $maxFilial = 200
    ): ?string {
        $normalized = $this->fromEncryption($documentEnc);
        if ($normalized !== null) {
            return $normalized;
        }

        if ($documentHash === null || trim($documentHash) === '') {
            return null;
        }

        return $this->fromHash($documentHash, $documentMasked, $maxFilial);
    }

    private function fromEncryption(?string $documentEnc): ?string
    {
        if ($documentEnc === null || trim($documentEnc) === '') {
            return null;
        }

        try {
            $normalized = Cnpj::normalize($this->credentials()->decrypt($documentEnc));
            if ($normalized !== '' && Cnpj::validate($normalized)) {
                return $normalized;
            }
        } catch (\Throwable) {
        }

        return null;
    }

    private function fromHash(string $documentHash, string $documentMasked, int $maxFilial): ?string
    {
        if (!preg_match('/^(\d{2})\.\*\*\*\.\*\*\*\/\*\*\*\*-(\d{2})$/', $documentMasked, $matches)) {
            return null;
        }

        $maxFilial = max(1, min(9999, $maxFilial));
        $prefix = $matches[1];
        $suffix = $matches[2];
        $secret = $this->hashSecret();

        for ($filialNumber = 1; $filialNumber <= $maxFilial; $filialNumber++) {
            $filial = $filialNumber === 1
                ? self::MATRIZ_FILIAL
                : str_pad((string) $filialNumber, 4, '0', STR_PAD_LEFT);

            for ($rootIndex = 0; $rootIndex < 1_000_000; $rootIndex++) {
                $root = str_pad((string) $rootIndex, 6, '0', STR_PAD_LEFT);
                $candidate = $prefix . $root . $filial . $suffix;
                if (!Cnpj::validate($candidate)) {
                    continue;
                }
                if (hash_equals(hash_hmac('sha256', $candidate, $secret), $documentHash)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    private function hashSecret(): string
    {
        $secret = (string) (getenv('APP_KEY') ?: getenv('APP_SECRET') ?: getenv('APP_ENCRYPTION_KEY'));

        if ($secret === '') {
            throw new RuntimeException('Nenhuma chave de aplicação configurada (APP_KEY/APP_SECRET/APP_ENCRYPTION_KEY).');
        }

        return $secret;
    }

    private function credentials(): CredentialService
    {
        return $this->credentials ??= new CredentialService();
    }
}