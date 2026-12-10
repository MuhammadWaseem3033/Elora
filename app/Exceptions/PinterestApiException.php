<?php

namespace App\Exceptions;

use RuntimeException;

class PinterestApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        public readonly ?string $apiErrorCode = null,
        public readonly ?string $retryAfter = null,
        public readonly bool $outcomeUnknown = false,
    ) {
        parent::__construct($message, $httpStatus);
    }

    public function isRateLimited(): bool
    {
        return $this->httpStatus === 429;
    }

    public function isAuthenticationError(): bool
    {
        return $this->httpStatus === 401;
    }

    public function isPermissionError(): bool
    {
        return $this->httpStatus === 403;
    }

    public function isServerError(): bool
    {
        return $this->httpStatus >= 500
            && $this->httpStatus <= 599;
    }

    public function requiresReconciliation(): bool
    {
        return $this->outcomeUnknown;
    }
}
