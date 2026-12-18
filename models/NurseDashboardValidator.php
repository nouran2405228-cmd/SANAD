<?php
declare(strict_types=1);
namespace Sanad\Models;

use DateTimeImmutable;

final class NurseDashboardValidator
{
    public function patientName(mixed $value): string
    {
        $name = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
        if (mb_strlen($name) > 100 || !preg_match('/^\p{L}[\p{L}\p{M} .\'-]+$/u', $name)) {
            throw new DashboardException('Enter a valid patient name.', 422);
        }
        return $name;
    }

    public function futureDate(mixed $value): string
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if (!$date || $date->format('Y-m-d') !== $value || $value < date('Y-m-d')) {
            throw new DashboardException('A future date is required.', 422);
        }
        return $value;
    }

    public function time(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
            throw new DashboardException('Enter a valid time.', 422);
        }
        return $value . ':00';
    }

    public function oneOf(mixed $value, array $allowed): string
    {
        if (!in_array($value, $allowed, true)) {
            throw new DashboardException('Invalid choice.', 422);
        }
        return $value;
    }
}
