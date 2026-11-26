<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class PasswordResetCompletionException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $statusCode,
        private readonly string $reasonCode
    ) {
        parent::__construct($message);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function reasonCode(): string
    {
        return $this->reasonCode;
    }
}
