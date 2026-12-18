<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use Sanad\Models\AdminIdentity;
use Sanad\Models\DashboardException;
use Sanad\Models\PatientAccessService;
use Sanad\Models\ReportingPeriod;

/**
 * HTTP-level logic for the Patient Access Manager dashboard: guard -> route ->
 * service. Returns plain arrays; patient_access_api.php turns them into JSON.
 *
 *   GET ?action=init|overview|records|visits|assigned_doctors|admissions|analytics
 */
final class PatientAccessDashboardController
{
    public function __construct(
        private readonly PatientAccessService $service,
        private readonly AdminRoleGuardInterface $guard,
        private readonly CsrfGuard $csrf
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function handle(string $method, array $query): array
    {
        $admin = $this->guard->authorize();

        if ($method !== 'GET') {
            throw new DashboardException('Method not allowed.', 405);
        }

        return match ($query['action'] ?? '') {
            'init' => [
                'profile' => $this->profile($admin),
                'csrf_token' => $this->csrf->token(), // needed by the Log Out button
                'overview' => $this->service->overview(),
                'records' => $this->service->patientRecords(),
                'visits' => $this->service->upcomingVisits(),
                'assigned_doctors' => $this->service->assignedDoctors(),
                'admissions' => $this->service->admissionLogs(),
                'analytics' => $this->service->analytics(ReportingPeriod::lastMonths()),
            ],
            'overview' => ['overview' => $this->service->overview()],
            'records' => ['records' => $this->service->patientRecords()],
            'visits' => ['visits' => $this->service->upcomingVisits()],
            'assigned_doctors' => ['assigned_doctors' => $this->service->assignedDoctors()],
            'admissions' => ['admissions' => $this->service->admissionLogs()],
            'analytics' => ['analytics' => $this->service->analytics(ReportingPeriod::lastMonths())],
            default => throw new DashboardException('Unknown action.', 404),
        };
    }

    /** @return array{user_id:int, full_name:string, admin_role:string} */
    private function profile(AdminIdentity $admin): array
    {
        return ['user_id' => $admin->userId, 'full_name' => $admin->fullName, 'admin_role' => $admin->adminRole];
    }
}
