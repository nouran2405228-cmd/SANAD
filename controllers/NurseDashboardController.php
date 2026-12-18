<?php
declare(strict_types=1);
namespace Sanad\Controllers;

use Sanad\Models\{DashboardException, NurseDashboardRepository, NurseDashboardValidator, VitalReading};

final class NurseDashboardController
{
    public function __construct(
        private readonly NurseDashboardRepository $repository,
        private readonly NurseDashboardValidator $validator,
        private readonly SessionManager $session,
        private readonly CsrfGuard $csrf
    ) {}

    public function handle(string $method, array $post): array
    {
        $this->session->start();
        if (empty($_SESSION['user_id'])) {
            throw new DashboardException('Please sign in.', 401);
        }
        $id = (int) $_SESSION['user_id'];
        if (($_SESSION['role'] ?? '') !== 'NURSE' || ($profile = $this->repository->profile($id)) === null) {
            throw new DashboardException('Nurse access required.', 403);
        }
        $doctors = $this->repository->doctors();
        if ($method === 'POST') {
            if (!$this->csrf->isValid(is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null)) {
                throw new DashboardException('Invalid security token. Reload the page.', 419);
            }
            if (($post['action'] ?? '') === 'logout') {
                $this->session->logout();
                return [];
            }
            $this->write($id, $doctors, $post);
        } elseif ($method !== 'GET') {
            throw new DashboardException('Method not allowed.', 405);
        }

        return [
            'csrf_token' => $this->csrf->token(),
            'nurse' => ['name' => $profile['full_name'], 'assignedDoctors' => array_keys($doctors)],
            'menu' => $this->repository->menu(),
        ] + $this->repository->snapshot($doctors);
    }

    private function write(int $nurseId, array $doctors, array $post): void
    {
        $v = $this->validator;
        $id = (int) ($post['id'] ?? 0);
        $doctor = fn(): int => $doctors[$v->oneOf($post['doctor'] ?? null, array_keys($doctors))];

        switch ($post['action'] ?? '') {
            case 'create_appointment':
                $this->repository->createAppointment($v->patientName($post['patient'] ?? null), $doctor(),
                    $v->futureDate($post['date'] ?? null), $v->time($post['time'] ?? null));
                break;
            case 'update_appointment':
                $this->repository->updateAppointment($id, $doctors, $doctor(), $v->futureDate($post['date'] ?? null), $v->time($post['time'] ?? null),
                    strtoupper($v->oneOf($post['status'] ?? null, ['scheduled', 'completed', 'postponed', 'cancelled'])));
                break;
            case 'delete_appointment':
                $this->repository->deleteAppointment($id, $doctors);
                break;
            case 'decide_request':
                $decision = $v->oneOf($post['decision'] ?? null, ['approve', 'reject', 'reschedule']);
                $move = $decision === 'reschedule';
                $this->repository->decideRequest($nurseId, $id, $doctors, $decision,
                    $move ? $v->futureDate($post['date'] ?? null) : null, $move ? $v->time($post['time'] ?? null) : null);
                break;
            case 'decide_service':
                $decision = $v->oneOf($post['decision'] ?? null, ['approve', 'reject', 'reschedule']);
                $move = $decision === 'reschedule';
                $this->repository->decideService($id, $decision,
                    $move ? $v->futureDate($post['date'] ?? null) : null, $move ? $v->time($post['time'] ?? null) : null);
                break;
            case 'record_vital':
                $vital = VitalReading::make((string) ($post['type'] ?? ''));
                $this->repository->recordVital($nurseId, (int) ($post['patient_id'] ?? 0), $vital, $vital->validate($post));
                break;
            default:
                throw new DashboardException('Unknown action.', 404);
        }
    }
}
