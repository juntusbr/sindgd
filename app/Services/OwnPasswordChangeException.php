<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class OwnPasswordChangeException extends RuntimeException
{
    public function __construct(
        string $message,
        private int $statusCode,
        private string $reasonCode,
        private ?int $retryAfter = null,
        private bool $invalidateSession = false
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

    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function shouldInvalidateSession(): bool
    {
        return $this->invalidateSession;
    }
}
