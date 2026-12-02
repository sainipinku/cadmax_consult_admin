<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Exception thrown when dispatching an OTP message through Meta WhatsApp Cloud API fails.
 */
class WhatsAppSendException extends RuntimeException
{
    public function __construct(
        private readonly ?int $metaCode = null,
        private readonly int $httpStatus = 502,
        private readonly ?string $fbTraceId = null,
        string $message = 'WhatsApp OTP delivery failed.',
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $metaCode ?? 0, $previous);
    }

    public function metaCode(): ?int
    {
        return $this->metaCode;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public function fbTraceId(): ?string
    {
        return $this->fbTraceId;
    }
}
