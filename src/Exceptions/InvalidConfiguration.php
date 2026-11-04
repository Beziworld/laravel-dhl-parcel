<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Exceptions;

/**
 * Raised when the package configuration is incomplete.
 */
final class InvalidConfiguration extends DhlParcelException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('DHL Parcel "%s" is not configured. Set %s in the environment.', $key, $env));
    }
}
