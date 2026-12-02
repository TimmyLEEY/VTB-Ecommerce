<?php

namespace App\Exceptions;

use RuntimeException;

class PaystackApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly bool $outcomeUncertain = false,
        public readonly bool $retryable = false,
    ) {
        parent::__construct($message);
    }

    public function isOutcomeUncertain(): bool
    {
        return $this->outcomeUncertain;
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }

    public function isAuthenticationError(): bool
    {
        return in_array(
            $this->httpStatus,
            [401, 403],
            true
        );
    }

    public function isRateLimited(): bool
    {
        return $this->httpStatus === 429;
    }

    public function isNotFound(): bool
    {
        return $this->httpStatus === 404;
    }
}