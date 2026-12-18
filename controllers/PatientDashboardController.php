<?php
declare(strict_types=1);
namespace Sanad\Controllers;

use Sanad\Models\DashboardException;
use Sanad\Models\MenuRepository;
use Sanad\Models\PatientBookingValidator;
use Sanad\Models\PatientDashboardRepository;

/** Request handling for the patient dashboard API (same contract as the doctor controller). */
final class PatientDashboardController
{
    public function __construct(
        private readonly PatientDashboardRepository $repository,
        private readonly MenuRepository $menus,
        private readonly PatientBookingValidator $validator,
        private readonly SessionManager $session,
        private readonly CsrfGuard $csrf
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(string $method, array $query, array $post): array
    {
        $this->session->start();
        if (empty($_SESSION['user_id'])) {
            throw new DashboardException('Please sign in.', 401);
        }
        $id = (int) $_SESSION['user_id'];
        // Re-checked against the database, so a suspended account loses access at once.
        if (($_SESSION['role'] ?? '') !== 'PATIENT' || ($profile = $this->repository->profile($id)) === null) {
            throw new DashboardException('Patient access required.', 403);
        }

        if ($method === 'GET') {
            return match ($query['action'] ?? '') {
                'csrf' => ['csrf_token' => $this->csrf->token()],
                'menu' => ['menu' => $this->menus->activeForRole('PATIENT')],
                'profile' => ['profile' => $profile],
                'prescriptions' => ['prescriptions' => $this->repository->prescriptions($id)],
                'requests' => ['requests' => $this->repository->requests($id)],
                'history' => ['history' => $this->repository->history($id)],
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
            case 'book_appointment':
                return ['request_id' => $this->repository->bookAppointment($id, $this->validator->appointment($post))];
            case 'book_service':
                return ['booking_id' => $this->repository->bookService($id, $this->validator->service($post))];
            case 'submit_review':
                $this->repository->saveReview($id, $this->validator->review($post));
                return [];
            case 'logout':
                $this->session->logout();
                return [];
            default:
                throw new DashboardException('Unknown action.', 404);
        }
    }
}
