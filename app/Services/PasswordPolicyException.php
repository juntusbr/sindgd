<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class PasswordPolicyException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly string $reasonCode,
        private readonly int $statusCode = 422
    ) {
        parent::__construct($message);
    }

    public function reasonCode(): string
    {
        return $this->reasonCode;
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }
}
