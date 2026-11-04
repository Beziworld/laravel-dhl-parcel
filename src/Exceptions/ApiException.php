<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Exceptions;

use Throwable;

/**
 * Raised when DHL24 WebAPI2 returns a SOAP fault or cannot be reached.
 *
 * DHL reports validation errors as SOAP faults with a readable (Polish)
 * faultstring, exposed unchanged by getMessage(); faultCode() returns the
 * SOAP fault code.
 */
final class ApiException extends DhlParcelException
{
    public function __construct(
        string $message,
        private readonly ?string $operation = null,
        private readonly ?string $faultCode = null,
        private readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    public static function fault(string $operation, string $code, string $message, ?int $httpStatus = null): self
    {
        return new self(sprintf('DHL24 %s failed: %s', $operation, $message), $operation, $code, $httpStatus);
    }

    public static function transport(string $operation, Throwable $previous): self
    {
        return new self('Could not connect to DHL24: ' . $previous->getMessage(), $operation, previous: $previous);
    }

    public function operation(): ?string
    {
        return $this->operation;
    }

    public function faultCode(): ?string
    {
        return $this->faultCode;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }
}
