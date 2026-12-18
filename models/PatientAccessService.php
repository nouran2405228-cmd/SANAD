<?php

declare(strict_types=1);

namespace Sanad\Models;

/**
 * DESIGN PATTERN - SERVICE LAYER
 *
 * Business layer between the controller and the repository: returns plain
 * arrays ready to be JSON-encoded. The role is read-only.
 */
final class PatientAccessService
{
    public function __construct(
        private readonly PatientAccessRepositoryInterface $repository,
        private readonly PatientAccessMapper $mapper
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function patientRecords(): array
    {
        return array_map($this->mapper->patientRecord(...), $this->repository->patientRecords());
    }

    /** @return list<array<string, mixed>> */
    public function upcomingVisits(): array
    {
        return array_map($this->mapper->upcomingVisit(...), $this->repository->upcomingVisits());
    }

    /** @return list<array<string, mixed>> */
    public function assignedDoctors(): array
    {
        return array_map($this->mapper->assignedDoctor(...), $this->repository->assignedDoctors());
    }

    /** @return list<array<string, mixed>> */
    public function admissionLogs(): array
    {
        return array_map($this->mapper->admissionLog(...), $this->repository->admissionLogs());
    }

    /** @return array<string, int> */
    public function overview(): array
    {
        return array_map('intval', $this->repository->overview());
    }

    /**
     * Every list has one entry per month, in the order of "months".
     *
     * @return array<string, mixed>
     */
    public function analytics(ReportingPeriod $period): array
    {
        $months = $period->months();
        $rates = $this->repository->appointmentRates($period);

        return [
            'months' => $months,
            'kpis' => [
                'appointmentCompletionRate' => array_map('floatval', $this->byMonth($months, $rates, 'completion_rate', 0)),
                'cancellationNoShowRate' => array_map('floatval', $this->byMonth($months, $rates, 'cancellation_rate', 0)),
                'mostBookedDiagnosticService' => $this->byMonth($months, $this->repository->diagnosticServices($period), 'service', '—'),
                'pendingApprovalQueue' => array_map('intval', $this->byMonth($months, $this->repository->pendingRequests($period), 'total', 0)),
            ],
            'clinics' => $this->clinics($months, $this->repository->bookingsByClinic($period)),
            'slots' => $this->timeSlots($months, $this->repository->bookingTimeSlots($period)),
        ];
    }

    /**
     * One value per month, taken from the first row of that month.
     *
     * @param list<string> $months
     * @param list<array<string, mixed>> $rows
     * @return list<mixed>
     */
    private function byMonth(array $months, array $rows, string $column, mixed $default): array
    {
        $values = [];
        foreach ($rows as $row) {
            $values[$row['month']] ??= $row[$column];
        }

        return array_map(static fn (string $month): mixed => $values[$month] ?? $default, $months);
    }

    /**
     * @param list<string> $months
     * @param list<array<string, mixed>> $rows
     * @return array{labels: list<string>, values: list<list<int>>}
     */
    private function clinics(array $months, array $rows): array
    {
        $labels = array_values(array_unique(array_column($rows, 'clinic')));
        $totals = [];
        foreach ($rows as $row) {
            $totals[$row['month']][$row['clinic']] = (int) $row['total'];
        }

        return [
            'labels' => $labels,
            'values' => array_map(
                static fn (string $month): array => array_map(
                    static fn (string $clinic): int => $totals[$month][$clinic] ?? 0,
                    $labels
                ),
                $months
            ),
        ];
    }

    /**
     * @param list<string> $months
     * @param list<array<string, mixed>> $rows
     * @return array<string, list<int>>
     */
    private function timeSlots(array $months, array $rows): array
    {
        $slots = [];
        foreach (['morning', 'afternoon', 'evening'] as $slot) {
            $slots[$slot] = array_map('intval', $this->byMonth($months, $rows, $slot, 0));
        }

        return $slots;
    }
}
