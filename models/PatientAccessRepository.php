<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;

/**
 * Reads the `v_pam_*` views. The joins and calculations live in the database
 * (XAMPP); this class only selects from the views and filters them.
 */
final class PatientAccessRepository implements PatientAccessRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function adminProfile(int $userId): ?array
    {
        return $this->select('SELECT * FROM v_pam_admins WHERE user_id = ?', [$userId])[0] ?? null;
    }

    public function patientRecords(): array
    {
        return $this->select('SELECT * FROM v_pam_patient_records ORDER BY medical_record_number');
    }

    public function upcomingVisits(): array
    {
        return $this->select('SELECT * FROM v_pam_upcoming_visits ORDER BY appointment_date, appointment_time, appointment_id');
    }

    public function assignedDoctors(): array
    {
        return $this->select('SELECT * FROM v_pam_assigned_doctors ORDER BY next_visit IS NULL, next_visit, doctor');
    }

    public function admissionLogs(): array
    {
        return $this->select('SELECT * FROM v_pam_admission_logs ORDER BY admitted_on DESC');
    }

    public function overview(): array
    {
        return $this->select('SELECT * FROM v_pam_overview')[0] ?? [];
    }

    public function appointmentRates(ReportingPeriod $period): array
    {
        return $this->selectForPeriod('v_pam_appointment_rates', $period);
    }

    public function pendingRequests(ReportingPeriod $period): array
    {
        return $this->selectForPeriod('v_pam_pending_requests', $period);
    }

    public function diagnosticServices(ReportingPeriod $period): array
    {
        return $this->selectForPeriod('v_pam_diagnostic_services', $period, 'month, total DESC, service');
    }

    public function bookingsByClinic(ReportingPeriod $period): array
    {
        return $this->selectForPeriod('v_pam_bookings_by_clinic', $period, 'clinic');
    }

    public function bookingTimeSlots(ReportingPeriod $period): array
    {
        return $this->selectForPeriod('v_pam_booking_time_slots', $period);
    }

    /**
     * @param string $view  A fixed name from this class, never user input.
     * @param string $order A fixed column list from this class, never user input.
     * @return list<array<string, mixed>>
     */
    private function selectForPeriod(string $view, ReportingPeriod $period, string $order = 'month'): array
    {
        return $this->select(
            "SELECT * FROM {$view} WHERE month BETWEEN ? AND ? ORDER BY {$order}",
            [$period->firstMonth(), $period->lastMonth()]
        );
    }

    /**
     * @param list<int|string> $parameters
     * @return list<array<string, mixed>>
     */
    private function select(string $sql, array $parameters = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
