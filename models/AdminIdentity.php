<?php

declare(strict_types=1);

namespace Sanad\Models;

/** Immutable value object: the admin account behind the current session. */
final class AdminIdentity
{
    public function __construct(
        public readonly int $userId,
        public readonly string $fullName,
        public readonly string $adminRole
    ) {
    }
}
