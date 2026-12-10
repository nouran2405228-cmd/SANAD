<?php

declare(strict_types=1);

namespace Sanad\Models;

/** Roles allowed by the `users.role` ENUM. */
enum UserRole: string
{
    case Admin = 'ADMIN';
    case Patient = 'PATIENT';
    case Doctor = 'DOCTOR';
    case Nurse = 'NURSE';

    /** Dashboard page (inside views/) the role lands on after sign-up/login. */
    public function dashboard(): string
    {
        return match ($this) {
            self::Admin => 'admin-dashboard.html',
            self::Doctor => 'doctor-dashboard.html',
            self::Nurse => 'nurse-dashboard.html',
            self::Patient => 'patient-dashboard.html',
        };
    }

    /** Staff accounts must be approved by an administrator before use. */
    public function requiresApproval(): bool
    {
        return $this !== self::Patient;
    }
}
