<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;

final class PatientContextStrategy implements ChatContextStrategyInterface
{
    public function buildContext(?int $userId, PDO $pdo): string
    {
        if ($userId === null || $userId < 1) {
            throw new DashboardException('Patient access required.', 403);
        }

        $repository = new PatientDashboardRepository($pdo);
        $profile = $repository->profile($userId);
        if ($profile === null) {
            throw new DashboardException('Patient access required.', 403);
        }

        return "Authenticated patient's own account context:\n"
            . (json_encode([
                'name' => $profile['full_name'],
                'upcoming_appointments' => $repository->upcomingAppointments($userId),
                'prescriptions_on_file' => $repository->recentPrescriptions($userId),
                'prescription_status_note' => 'The available database fields do not identify whether a prescription is active. Do not describe these entries as active or current.',
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}');
    }
}
