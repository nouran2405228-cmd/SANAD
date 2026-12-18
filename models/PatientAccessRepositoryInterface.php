<?php

declare(strict_types=1);

namespace Sanad\Models;

/**
 * DESIGN PATTERN - REPOSITORY
 *
 * Data the Patient Access Manager dashboard needs. Callers depend on this
 * contract, so the storage can be replaced (or mocked) without touching them.
 */
interface PatientAccessRepositoryInterface
{
    /** @return array<string, mixed>|null */
    public function adminProfile(int $userId): ?array;

    /** @return list<array<string, mixed>> */
    public function patientRecords(): array;

    /** @return list<array<string, mixed>> */
    public function upcomingVisits(): array;

    /** @return list<array<string, mixed>> */
    public function assignedDoctors(): array;

    /** @return list<array<string, mixed>> */
    public function admissionLogs(): array;

    /** @return array<string, mixed> */
    public function overview(): array;

    /** @return list<array<string, mixed>> */
    public function appointmentRates(ReportingPeriod $period): array;

    /** @return list<array<string, mixed>> */
    public function pendingRequests(ReportingPeriod $period): array;

    /** @return list<array<string, mixed>> */
    public function diagnosticServices(ReportingPeriod $period): array;

    /** @return list<array<string, mixed>> */
    public function bookingsByClinic(ReportingPeriod $period): array;

    /** @return list<array<string, mixed>> */
    public function bookingTimeSlots(ReportingPeriod $period): array;
}
