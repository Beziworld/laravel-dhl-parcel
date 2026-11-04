<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel\Exceptions;

use RuntimeException;

/**
 * Base exception for every error raised by the DHL Parcel integration.
 */
class DhlParcelException extends RuntimeException {}
