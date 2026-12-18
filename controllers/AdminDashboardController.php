<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use Sanad\Models\AdminDashboardRepository;
use Sanad\Models\AdminDashboardValidator;
use Sanad\Models\DashboardException;

final class AdminDashboardController
{
    public function __construct(
        private readonly AdminDashboardRepository $repository,
        private readonly SessionManager $session,
        private readonly CsrfGuard $csrf,
        private readonly AdminDashboardValidator $validator
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public function handle(string $method, array $query, array $post): array
    {
        $this->session->start();
        $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false) {
            throw new DashboardException('Please sign in.', 401);
        }
        if (($_SESSION['role'] ?? '') !== 'ADMIN') {
            throw new DashboardException('Hospital administrator access required.', 403);
        }

        $profile = $this->repository->adminProfile($userId);
        if ($profile === null || ($profile['admin_role'] ?? null) !== 'hospital_admin') {
            throw new DashboardException('Hospital administrator access required.', 403);
        }

        if ($method === 'GET') {
            return match ($query['action'] ?? '') {
                'init' => [
                    'profile' => $profile,
                    'csrf_token' => $this->csrf->token(),
                    'overview' => $this->repository->overview(),
                    'staff' => $this->repository->staff(),
                    'staff_requests' => $this->repository->staffRequests(),
                    'departments' => $this->repository->departments(),
                    'doctors' => $this->repository->doctors(),
                    'nurses' => $this->repository->nurses(),
                    'resources' => $this->repository->resources(),
                    'inventory' => $this->repository->inventory(),
                ],
                'overview' => ['overview' => $this->repository->overview()],
                'staff' => ['staff' => $this->repository->staff()],
                'staff_requests' => ['staff_requests' => $this->repository->staffRequests()],
                'departments' => ['departments' => $this->repository->departments()],
                'doctors' => ['doctors' => $this->repository->doctors()],
                'nurses' => ['nurses' => $this->repository->nurses()],
                'resources' => ['resources' => $this->repository->resources()],
                'inventory' => ['inventory' => $this->repository->inventory()],
                default => throw new DashboardException('Unknown action.', 404),
            };
        }

        if ($method !== 'POST') {
            throw new DashboardException('Method not allowed.', 405);
        }

        $token = is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null;
        if (!$this->csrf->isValid($token)) {
            throw new DashboardException('Invalid security token. Reload the page.', 403);
        }

        return $this->mutate($post);
    }

    /** @param array<string, mixed> $post
     *  @return array<string, mixed>
     */
    private function mutate(array $post): array
    {
        $action = is_string($post['action'] ?? null) ? $post['action'] : '';
        switch ($action) {
            case 'create_staff':
                return ['id' => $this->repository->createStaff($this->validator->validate('staff', $post))];
            case 'update_staff':
                $this->repository->updateStaff(
                    $this->validator->id($post),
                    $this->validator->validate('staff', $post)
                );
                return [];
            case 'delete_staff':
                $this->repository->deleteStaff($this->validator->id($post));
                return [];
            case 'create_department':
                return ['id' => $this->repository->createDepartment($this->validator->validate('department', $post))];
            case 'update_department':
                $this->repository->updateDepartment(
                    $this->validator->id($post),
                    $this->validator->validate('department', $post)
                );
                return [];
            case 'set_department_status':
                $status = is_string($post['status'] ?? null) ? $post['status'] : '';
                if (!in_array($status, ['active', 'archived'], true)) {
                    throw new DashboardException('Invalid department status.', 422);
                }
                $this->repository->setDepartmentStatus($this->validator->id($post), $status);
                return [];
            case 'delete_department':
                $this->repository->deleteDepartment($this->validator->id($post));
                return [];
            case 'create_doctor':
                return ['id' => $this->repository->createDoctor($this->validator->validate('doctor', $post))];
            case 'update_doctor':
                $this->repository->updateDoctor(
                    $this->validator->id($post),
                    $this->validator->validate('doctor', $post)
                );
                return [];
            case 'delete_doctor':
                $this->repository->deleteDoctor($this->validator->id($post));
                return [];
            case 'delete_nurse':
                $this->repository->deleteNurse($this->validator->id($post));
                return [];
            case 'create_resource':
                return ['id' => $this->repository->createResource($this->validator->validate('resource', $post))];
            case 'update_resource':
                $code = is_string($post['id'] ?? null) ? trim($post['id']) : '';
                if ($code === '' || strlen($code) > 40) {
                    throw new DashboardException('Invalid resource id.', 422);
                }
                $this->repository->updateResource($code, $this->validator->validate('resource', $post));
                return [];
            case 'delete_resource':
                $code = is_string($post['id'] ?? null) ? trim($post['id']) : '';
                if ($code === '' || strlen($code) > 40) {
                    throw new DashboardException('Invalid resource id.', 422);
                }
                $this->repository->deleteResource($code);
                return [];
            case 'create_inventory':
                return ['id' => $this->repository->createInventory($this->validator->validate('inventory', $post))];
            case 'update_inventory':
                $this->repository->updateInventory(
                    $this->validator->id($post, allowZero: true),
                    $this->validator->validate('inventory', $post)
                );
                return [];
            case 'delete_inventory':
                $this->repository->deleteInventory($this->validator->id($post, allowZero: true));
                return [];
            case 'decrease_inventory':
                $this->repository->decreaseInventory($this->validator->id($post, allowZero: true));
                return [];
            case 'approve_staff_request':
                $this->repository->approveStaffRequest($this->validator->id($post, 'request_id'));
                return [];
            case 'reject_staff_request':
                $this->repository->rejectStaffRequest($this->validator->id($post, 'request_id'));
                return [];
            default:
                throw new DashboardException('Unknown action.', 404);
        }
    }
}
