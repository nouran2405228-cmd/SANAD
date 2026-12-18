<?php

declare(strict_types=1);

namespace Sanad\Models;

/** Immutable value object describing a freshly registered user. */
final class User
{
    public function __construct(
        public readonly int $userId,
        public readonly string $fullName,
        public readonly UserRole $role,
        public readonly string $accountStatus
    ) {
    }

    public function isActive(): bool
    {
        return $this->accountStatus === 'ACTIVE';
    }
}
