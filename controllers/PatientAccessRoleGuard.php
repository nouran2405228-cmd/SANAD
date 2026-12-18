<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use Sanad\Models\AdminIdentity;
use Sanad\Models\DashboardException;
use Sanad\Models\PatientAccessRepositoryInterface;

/**
 * Lets only an active, approved ADMIN with admin_role patient_access_manager
 * through. The session says who the user is; the database decides what the
 * user may do, so a suspended account loses access at once.
 */
final class PatientAccessRoleGuard implements AdminRoleGuardInterface
{
    /** @param list<string> $allowedAdminRoles */
    public function __construct(
        private readonly SessionManager $session,
        private readonly PatientAccessRepositoryInterface $repository,
        private readonly array $allowedAdminRoles = ['patient_access_manager']
    ) {
    }

    public function authorize(): AdminIdentity
    {
        $this->session->start();

        $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false) {
            throw new DashboardException('Please sign in.', 401);
        }
        if (($_SESSION['role'] ?? '') !== 'ADMIN') {
            throw new DashboardException('Patient Access Manager access required.', 403);
        }

        $profile = $this->repository->adminProfile($userId);
        if ($profile === null || !in_array($profile['admin_role'], $this->allowedAdminRoles, true)) {
            throw new DashboardException('Patient Access Manager access required.', 403);
        }

        return new AdminIdentity((int) $profile['user_id'], (string) $profile['full_name'], (string) $profile['admin_role']);
    }
}
