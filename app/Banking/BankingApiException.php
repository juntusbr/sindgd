<?php

declare(strict_types=1);

namespace App\Banking;

/**
 * Lançada por ApiProviders em falhas HTTP ou de rede.
 * isRetryable() = true para 5xx, timeouts e para o 401/403 final de
 * registerBoleto no Sicoob (depois de uma renovação de token). Os demais 4xx,
 * inclusive validação cadastral, continuam falha definitiva.
 */
final class BankingApiException extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $httpStatus = 0,
        ?\Throwable $previous = null,
        private readonly ?string $technicalMessage = null,
        private readonly ?string $provider = null,
        private readonly ?string $operation = null,
        private readonly ?string $category = null,
        private readonly ?string $bankCode = null,
        private readonly ?string $actionHint = null,
        private readonly ?bool $retryable = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromBankError(
        string $provider,
        string $operation,
        int $httpStatus,
        string $rawMessage,
        string $fallback,
        ?\Throwable $previous = null
    ): self {
        $error = BankApiErrorTranslator::translate($provider, $operation, $httpStatus, $rawMessage, $fallback);

        return new self(
            $error['message'],
            $httpStatus,
            $previous,
            $error['technical_message'],
            $provider,
            $operation,
            $error['category'],
            $error['bank_code'],
            $error['action_hint'],
            $error['retryable']
        );
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getTechnicalMessage(): string
    {
        return $this->technicalMessage ?? $this->getMessage();
    }

    public function getProvider(): ?string
    {
        return $this->provider;
    }

    public function getOperation(): ?string
    {
        return $this->operation;
    }

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function getBankCode(): ?string
    {
        return $this->bankCode;
    }

    public function getActionHint(): ?string
    {
        return $this->actionHint;
    }

    /** 5xx, rede (0) ou o flag do tradutor. 400/409/422 seguem definitivos. */
    public function isRetryable(): bool
    {
        return $this->retryable ?? ($this->httpStatus === 0 || $this->httpStatus >= 500);
    }

    /** @return array<string, mixed> */
    public function toUserPayload(): array
    {
        return array_filter([
            'provider' => $this->provider,
            'operation' => $this->operation,
            'category' => $this->category,
            'bank_code' => $this->bankCode,
            'http_status' => $this->httpStatus > 0 ? $this->httpStatus : null,
            'retryable' => $this->isRetryable(),
            'action_hint' => $this->actionHint,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
