<?php

declare(strict_types=1);

namespace Sanad\Models;

class ChatContextFactory
{
    public function forRole(?string $role): ChatContextStrategyInterface
    {
        if ($role === null) {
            return new GuestContextStrategy();
        }

        $userRole = UserRole::tryFrom($role);
        if ($userRole === null) {
            throw new DashboardException('Invalid account role.', 403);
        }

        return match ($userRole) {
            UserRole::Patient => new PatientContextStrategy(),
            UserRole::Doctor => new DoctorContextStrategy(),
            UserRole::Nurse, UserRole::Admin => new LimitedRoleContextStrategy(),
        };
    }
}
