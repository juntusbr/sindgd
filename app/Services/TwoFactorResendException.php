<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class TwoFactorResendException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $statusCode,
        private readonly string $reasonCode,
        private readonly bool $challengeInvalidated = false,
        private readonly ?int $retryAfter = null,
        private readonly int $attemptCount = 0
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

    public function challengeInvalidated(): bool
    {
        return $this->challengeInvalidated;
    }

    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function attemptCount(): int
    {
        return $this->attemptCount;
    }
}
