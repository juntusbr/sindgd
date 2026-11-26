<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class PasswordPolicyService
{
    public const MIN_CHARACTERS = 12;
    public const MAX_BYTES = 72;
    public const DEFAULT_HISTORY_LIMIT = 5;

    /** @var callable(string): bool */
    private $compromisedChecker;

    /** @param null|callable(string): bool $compromisedChecker */
    public function __construct(?callable $compromisedChecker = null)
    {
        $this->compromisedChecker = $compromisedChecker ?? fn (string $password): bool =>
            $this->isInConfiguredCompromisedList($password);
    }

    /** @param list<string> $recentHashes */
    public function assertAcceptable(
        string $password,
        ?string $currentHash = null,
        array $recentHashes = []
    ): void {
        $characterLength = mb_strlen($password, 'UTF-8');
        $byteLength = strlen($password);

        if ($characterLength < self::MIN_CHARACTERS) {
            throw new PasswordPolicyException(
                'A senha deve ter pelo menos 12 caracteres.',
                'password_too_short'
            );
        }

        if ($byteLength > self::MAX_BYTES) {
            throw new PasswordPolicyException(
                'A senha deve ter no máximo 72 bytes.',
                'password_too_long'
            );
        }

        if (preg_match('/[\x00-\x1F\x7F]/u', $password)) {
            throw new PasswordPolicyException(
                'A senha não pode conter caracteres de controle.',
                'password_has_controls'
            );
        }

        $categories = 0;
        $categories += preg_match('/\p{Ll}/u', $password) === 1 ? 1 : 0;
        $categories += preg_match('/\p{Lu}/u', $password) === 1 ? 1 : 0;
        $categories += preg_match('/\p{N}/u', $password) === 1 ? 1 : 0;
        $categories += preg_match('/[^\p{L}\p{N}\s]/u', $password) === 1 ? 1 : 0;
        $passphrase = $characterLength >= 16
            && preg_match('/\S+\s+\S+\s+\S+/u', trim($password)) === 1;

        if ($categories < 3 && !$passphrase) {
            throw new PasswordPolicyException(
                'Use uma senha mais forte, combinando ao menos três tipos de caracteres ou uma frase-senha longa.',
                'password_too_weak'
            );
        }

        try {
            $compromised = (bool) ($this->compromisedChecker)($password);
        } catch (PasswordPolicyException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new PasswordPolicyException(
                'Não foi possível validar a senha com segurança. Tente novamente mais tarde.',
                'compromised_check_unavailable',
                503
            );
        }

        if ($compromised) {
            throw new PasswordPolicyException(
                'Escolha outra senha: esta aparece em uma lista de credenciais comprometidas.',
                'password_compromised'
            );
        }

        $hashes = array_values(array_filter(array_merge(
            $currentHash !== null ? [$currentHash] : [],
            $recentHashes
        ), static fn (mixed $hash): bool => is_string($hash) && $hash !== ''));

        foreach ($hashes as $hash) {
            if (password_verify($password, $hash)) {
                throw new PasswordPolicyException(
                    'A nova senha não pode reutilizar uma senha recente.',
                    'password_recently_used'
                );
            }
        }
    }

    public function historyLimit(): int
    {
        $configured = filter_var(
            getenv('PASSWORD_HISTORY_LIMIT') ?: self::DEFAULT_HISTORY_LIMIT,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 20]]
        );

        return $configured === false ? self::DEFAULT_HISTORY_LIMIT : (int) $configured;
    }

    private function isInConfiguredCompromisedList(string $password): bool
    {
        $configuredPath = trim((string) getenv('PASSWORD_COMPROMISED_LIST_PATH'));
        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
        $path = $configuredPath !== '' ? $configuredPath : 'resources/security/compromised-passwords.sha1';

        if (!str_starts_with($path, '/')) {
            $path = $basePath . '/' . ltrim($path, '/');
        }

        if (!is_readable($path)) {
            throw new RuntimeException('Lista de senhas comprometidas indisponível.');
        }

        $candidate = strtoupper(sha1($password));
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Lista de senhas comprometidas indisponível.');
        }

        try {
            while (($line = fgets($handle)) !== false) {
                $hash = strtoupper(trim(explode(':', $line, 2)[0]));
                if (preg_match('/^[A-F0-9]{40}$/', $hash) === 1 && hash_equals($hash, $candidate)) {
                    return true;
                }
            }
        } finally {
            fclose($handle);
        }

        return false;
    }
}
