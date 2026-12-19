<?php
//hi
declare(strict_types=1);

namespace Sanad\Controllers;

use Sanad\Models\AdminIdentity;
use Sanad\Models\DashboardException;
use Sanad\Models\HrManagerService;

/**
 * HTTP-level logic for the HR Manager dashboard: guard -> CSRF -> route ->
 * service. Returns plain arrays; hr_manager_api.php turns them into JSON.
 *
 *   GET  ?action=init|csrf|overview|analytics|staff_requests|staff|staff_member|doctors|nurses|departments|menu
 *   POST action=approve_staff_request|reject_staff_request|create_staff|update_staff|
 *               toggle_staff_active|delete_staff|create_doctor|update_doctor|delete_doctor|
 *               create_nurse|update_nurse|delete_nurse|create_department   (+ csrf_token)
 */
final class HrManagerDashboardController
{
    public function __construct(
        private readonly HrManagerService $service,
        private readonly AdminRoleGuardInterface $guard,
        private readonly CsrfGuard $csrf
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public function handle(string $method, array $query, array $post): array
    {
        $admin = $this->guard->authorize();

        if ($method === 'GET') {
            return $this->read($admin, $query);
        }
        if ($method !== 'POST') {
            throw new DashboardException('Method not allowed.', 405);
        }

        $token = is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null;
        if (!$this->csrf->isValid($token)) {
            throw new DashboardException('Invalid security token. Reload the page.', 403);
        }

        return $this->mutate($admin, $post);
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private function read(AdminIdentity $admin, array $query): array
    {
        return match ($query['action'] ?? '') {
            'init' => [
                'profile' => $this->profile($admin),
                'csrf_token' => $this->csrf->token(),
                'overview' => $this->service->overview(),
                'analytics' => $this->service->analytics(),
                'staff_requests' => $this->service->staffRequests(),
                'staff' => $this->service->staffList([]),
                'doctors' => $this->service->doctors(),
                'nurses' => $this->service->nurses(),
                'departments' => $this->service->departments(),
                'menu' => $this->service->menu(),
            ],
            'csrf' => ['csrf_token' => $this->csrf->token()],
            'overview' => ['overview' => $this->service->overview()],
            'analytics' => ['analytics' => $this->service->analytics()],
            'staff_requests' => ['staff_requests' => $this->service->staffRequests()],
            'staff' => ['staff' => $this->service->staffList($query)],
            'staff_member' => ['staff' => $this->service->staffMember($query)],
            'doctors' => ['doctors' => $this->service->doctors()],
            'nurses' => ['nurses' => $this->service->nurses()],
            'departments' => ['departments' => $this->service->departments()],
            'menu' => ['menu' => $this->service->menu()],
            default => throw new DashboardException('Unknown action.', 404),
        };
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function mutate(AdminIdentity $admin, array $post): array
    {
        $action = is_string($post['action'] ?? null) ? $post['action'] : '';

        return match ($action) {
            'approve_staff_request' => $this->decide($post, 'approve', $admin),
            'reject_staff_request' => $this->decide($post, 'reject', $admin),
            'create_staff' => ['staff' => $this->service->createStaff($post)],
            'update_staff' => ['staff' => $this->service->updateStaff($post)],
            'toggle_staff_active' => ['staff' => $this->service->toggleStaffActive($post)],
            'delete_staff' => $this->remove(fn () => $this->service->deleteStaff($post)),
            'create_doctor' => ['doctor' => $this->service->createDoctor($post)],
            'update_doctor' => ['doctor' => $this->service->updateDoctor($post)],
            'delete_doctor' => $this->remove(fn () => $this->service->deleteDoctor($post)),
            'create_nurse' => ['nurse' => $this->service->createNurse($post)],
            'update_nurse' => ['nurse' => $this->service->updateNurse($post)],
            'delete_nurse' => $this->remove(fn () => $this->service->deleteNurse($post)),
            'create_department' => ['id' => $this->service->createDepartment($post)],
            default => throw new DashboardException('Unknown action.', 404),
        };
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function decide(array $post, string $decision, AdminIdentity $admin): array
    {
        return ['request' => $this->service->decideStaffRequest($post, $decision, $admin)];
    }

    /** Runs a delete and answers with an empty payload (just {"success": true}). */
    private function remove(callable $delete): array
    {
        $delete();

        return [];
    }

    /** @return array{user_id:int, full_name:string, admin_role:string} */
    private function profile(AdminIdentity $admin): array
    {
        return ['user_id' => $admin->userId, 'full_name' => $admin->fullName, 'admin_role' => $admin->adminRole];
    }
}
