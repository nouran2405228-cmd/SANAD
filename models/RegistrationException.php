<?php

declare(strict_types=1);

namespace Sanad\Models;

use RuntimeException;
use Throwable;

/** Raised when a registration cannot be completed. Carries a message code. */
class RegistrationException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, ?Throwable $previous = null)
    {
        parent::__construct($errorCode, 0, $previous);
    }
}
