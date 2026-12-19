<?php
declare(strict_types=1);
namespace Sanad\Controllers;

use Sanad\Models\DashboardException;
use Sanad\Models\DoctorDashboardRepository;
use Sanad\Models\MenuRepository;

final class DoctorDashboardController
{
    private const STATUSES = ['CONFIRMED', 'COMPLETED', 'CANCELLED'];

    public function __construct(
        private readonly DoctorDashboardRepository $repository,
        private readonly MenuRepository $menus,
        private readonly SessionManager $session,
        private readonly CsrfGuard $csrf
    ) {}

    public function handle(string $method, array $query, array $post): array
    {
        $this->session->start();
        if (empty($_SESSION['user_id'])) {
            throw new DashboardException('Please sign in.', 401);
        }
        $id = (int) $_SESSION['user_id'];
        // Re-checked against the database, so a suspended account loses access at once.
        if (($_SESSION['role'] ?? '') !== 'DOCTOR' || ($profile = $this->repository->profile($id)) === null) {
            throw new DashboardException('Doctor access required.', 403);
        }

        if ($method === 'GET') {
            return match ($query['action'] ?? '') {
                'csrf' => ['csrf_token' => $this->csrf->token()],
                'menu' => ['menu' => $this->menus->activeForRole('DOCTOR')],
                'profile' => ['profile' => $profile],
                'appointments' => ['appointments' => $this->repository->appointments($id)],
                'records' => ['records' => $this->repository->patientRecords($id)],
                'vitals' => ['vitals' => $this->repository->patientVitals($id)],
                'stats' => ['stats' => $this->repository->monthlyStats($id)],
                'nurses' => ['nurses' => $this->repository->nurses()],
                default => throw new DashboardException('Unknown action.', 404),
            };
        }
        if ($method !== 'POST') {
            throw new DashboardException('Method not allowed.', 405);
        }
        $token = $post['csrf_token'] ?? null;
        if (!$this->csrf->isValid(is_string($token) ? $token : null)) {
            throw new DashboardException('Invalid security token. Reload the page.', 419);
        }

        switch ($post['action'] ?? '') {
            case 'update_status':
                $status = $this->text($post, 'status', 20);
                if (!in_array($status, self::STATUSES, true)) {
                    throw new DashboardException('Invalid status.', 422);
                }
                $this->repository->updateStatus($id, (int) ($post['appointment_id'] ?? 0), $status);
                return [];
            case 'prescribe':
                $item = [
                    'medication' => $this->text($post, 'medication', 100),
                    'dosage' => $this->text($post, 'dosage', 60),
                    'frequency' => $this->text($post, 'frequency', 80),
                    'duration' => $this->text($post, 'duration', 60),
                    'instructions' => $this->text($post, 'instructions', 500, false),
                ];
                return ['prescription_id' => $this->repository->createPrescription($id, (int) ($post['patient_id'] ?? 0), [$item], $this->text($post, 'diagnosis', 200, false) ?: null)];
            case 'save_record':
                $this->repository->saveMedicalRecord($id, (int) ($post['patient_id'] ?? 0),
                    $this->text($post, 'allergies', 255, false) ?: null,
                    $this->text($post, 'conditions', 255, false) ?: null,
                    $this->text($post, 'medications', 255, false) ?: null);
                return [];
            case 'assign_task':
                return ['task_id' => $this->repository->assignTask(
                    $id, (int) ($post['nurse_id'] ?? 0), (int) ($post['patient_id'] ?? 0), $this->text($post, 'description', 500)
                )];
            case 'logout':
                $this->session->logout();
                return [];
            default:
                throw new DashboardException('Unknown action.', 404);
        }
    }

    private function text(array $post, string $key, int $max, bool $required = true): string
    {
        $value = is_string($post[$key] ?? null) ? trim($post[$key]) : '';
        if (($required && $value === '') || mb_strlen($value) > $max) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }
        return $value;
    }
}
