<?php

declare(strict_types=1);

namespace Sanad\Models;

/** A UNIQUE constraint (e.g. users.email) rejected the insert. */
final class DuplicateUserException extends RegistrationException
{
}
