<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;

final class  DoctorContextStrategy implements ChatContextStrategyInterface
{
    public function buildContext(?int $userId, PDO $pdo): string
    {
        if ($userId === null || $userId < 1) {
            throw new DashboardException('Doctor access required.', 403);
        }

        $repository = new DoctorDashboardRepository($pdo);
        $profile = $repository->profile($userId);
        if ($profile === null) {
            throw new DashboardException('Doctor access required.', 403);
        }

        $today = date('Y-m-d');
        $appointments = array_values(array_filter(
            $repository->appointments($userId),
            static fn (array $appointment): bool =>
                in_array($appointment['status'], ['SCHEDULED', 'CONFIRMED', 'POSTPONED'], true)
                    && $appointment['appointment_date'] >= $today
        ));
        $appointments = array_slice($appointments, 0, 20);

        return "Authenticated doctor's schedule context:\n"
            . (json_encode([
                'doctor' => $profile['full_name'],
                'department' => $profile['department'],
                'upcoming_assigned_appointments' => array_map(static fn (array $appointment): array => [
                    'date' => $appointment['appointment_date'],
                    'time' => $appointment['time'],
                    'status' => $appointment['status'],
                    'reason' => $appointment['reason'],
                ], $appointments),
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}');
    }
}
