<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use Sanad\Models\AdminIdentity;
use Sanad\Models\DashboardException;
use Sanad\Models\HrManagerRepository;

/**
 * Lets only an active, approved ADMIN with admin_role hr_manager (or
 * hospital_admin) through. The session says who the user is; the database
 * decides what the user may do, so a suspended account loses access at once.
 */
final class HrManagerRoleGuard implements AdminRoleGuardInterface
{
    /** @param list<string> $allowedAdminRoles */
    public function __construct(
        private readonly SessionManager $session,
        private readonly HrManagerRepository $repository,
        private readonly array $allowedAdminRoles = ['hr_manager', 'hospital_admin']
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
            throw new DashboardException('HR manager access required.', 403);
        }

        $profile = $this->repository->adminProfile($userId);
        if ($profile === null || !in_array($profile['admin_role'], $this->allowedAdminRoles, true)) {
            throw new DashboardException('HR manager access required.', 403);
        }

        return new AdminIdentity($profile['user_id'], $profile['full_name'], $profile['admin_role']);
    }
}
