<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use Sanad\Models\SignUpMessages;
use Sanad\Models\User;
use Sanad\Models\UserRepository;
use Sanad\Models\UserRole;

/**
 * Database login. Pending non-patient accounts are refused with the
 * "pending approval" message; everyone else is logged in normally.
 */
class LoginController
{
    private const ADMIN_ROLES = ['hospital_admin', 'patient_access_manager', 'hr_manager'];

    public function __construct(
        private readonly UserRepository $repository,
        private readonly SessionManager $session,
        private readonly CsrfGuard $csrf
    ) {
    }

    /**
     * @param array<string, mixed> $input Raw POST data
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handle(string $method, array $input): array
    {
        $lang = ($input['lang'] ?? 'en') === 'ar' ? 'ar' : 'en';

        if ($method !== 'POST') {
            return $this->failure(405, 'invalid', 'method_not_allowed', $lang);
        }

        $token = isset($input['csrf_token']) && is_string($input['csrf_token']) ? $input['csrf_token'] : null;
        if (!$this->csrf->isValid($token)) {
            return $this->failure(403, 'csrf', 'csrf_invalid', $lang);
        }

        $email = strtolower(trim(is_string($input['identity'] ?? null) ? $input['identity'] : ''));
        $password = is_string($input['loginPassword'] ?? null) ? $input['loginPassword'] : '';

        $row = $this->repository->findForLogin($email);
        if ($row === null || !password_verify($password, (string) $row['password_hash'])) {
            return $this->failure(401, 'invalid', 'login_invalid', $lang);
        }

        $role = UserRole::from((string) $row['role']);

        // Non-patient account still waiting for approval: no login.
        if ($role->requiresApproval() && $row['approval_status'] === 'pending') {
            return $this->failure(403, 'pending', 'success_pending', $lang);
        }
        if ($row['account_status'] !== 'ACTIVE') {
            return $this->failure(401, 'invalid', 'login_invalid', $lang);
        }

        $user = new User((int) $row['user_id'], (string) $row['full_name'], $role, (string) $row['account_status']);
        $this->session->loginUser($user);

        $adminRole = in_array($row['admin_role'], self::ADMIN_ROLES, true) ? $row['admin_role'] : 'hospital_admin';

        return [
            'status' => 200,
            'body' => [
                'success' => true,
                'code' => 'ok',
                'redirect' => $role->dashboard(),
                'session' => [
                    'name' => $user->fullName,
                    'role' => strtolower($role->value),
                    'adminRole' => $role === UserRole::Admin ? $adminRole : null,
                ],
            ],
        ];
    }

    /** @return array{status: int, body: array<string, mixed>} */
    private function failure(int $status, string $code, string $messageCode, string $lang): array
    {
        return [
            'status' => $status,
            'body' => [
                'success' => false,
                'code' => $code,
                'message' => SignUpMessages::get($messageCode, $lang),
            ],
        ];
    }
}
