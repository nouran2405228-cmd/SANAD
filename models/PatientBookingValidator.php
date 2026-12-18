<?php
declare(strict_types=1);
namespace Sanad\Models;

use DateTimeImmutable;

/**
 * Server-side validation of everything a patient can submit.
 * It has no database access, so it is fully unit-testable. Every method either
 * returns clean, typed values or throws a DashboardException with HTTP 422.
 */
final class PatientBookingValidator
{
    public const REASON_MAX = 140;
    public const NOTES_MAX = 140;
    public const REVIEW_MAX = 600;

    /** @param DateTimeImmutable $now injected so tests can fix the clock */
    public function __construct(private readonly DateTimeImmutable $now = new DateTimeImmutable())
    {
    }

    /** @return array{doctor_id:int, date:string, time:string, reason:string} */
    public function appointment(array $input): array
    {
        $doctorId = $this->positiveInt($input, 'doctor_id', 'Choose a doctor.');
        $time = $this->slot($input, BookingSlots::APPOINTMENT);

        return [
            'doctor_id' => $doctorId,
            'date' => $this->bookingDate($input, $time),
            'time' => $time,
            'reason' => $this->text($input, 'reason', self::REASON_MAX, 'Reason for visit'),
        ];
    }

    /** @return array{service_code:string, date:string, time:string, notes:?string} */
    public function service(array $input): array
    {
        $code = $this->string($input, 'service_code');
        if ($code === '' || mb_strlen($code) > 40 || preg_match('/^[a-z0-9-]+$/', $code) !== 1) {
            throw new DashboardException('Choose a service.', 422);
        }
        $time = $this->slot($input, BookingSlots::SERVICE);
        $notes = $this->text($input, 'notes', self::NOTES_MAX, 'Notes', false);

        return [
            'service_code' => $code,
            'date' => $this->bookingDate($input, $time),
            'time' => $time,
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    /** @return array{kind:string, ref_id:int, rating:int, feedback:string} */
    public function review(array $input): array
    {
        $kind = $this->string($input, 'kind');
        if (!in_array($kind, ['appointment', 'service'], true)) {
            throw new DashboardException('Invalid review target.', 422);
        }
        $rating = $this->string($input, 'rating');
        if (preg_match('/^[1-5]$/', $rating) !== 1) {
            throw new DashboardException('Select a star rating first.', 422);
        }

        return [
            'kind' => $kind,
            'ref_id' => $this->positiveInt($input, 'ref_id', 'Invalid review target.'),
            'rating' => (int) $rating,
            'feedback' => $this->text($input, 'feedback', self::REVIEW_MAX, 'Review'),
        ];
    }

    /**
     * The forms only ask for month and day. The date used is the next real
     * occurrence of that day (so 29 Feb is accepted, 31 Apr is not) that is not in the past.
     */
    private function bookingDate(array $input, string $time): string
    {
        $month = $this->string($input, 'month');
        $day = $this->string($input, 'day');
        if (preg_match('/^\d{1,2}$/', $month) !== 1 || preg_match('/^\d{1,2}$/', $day) !== 1) {
            throw new DashboardException('Choose a valid date.', 422);
        }
        $month = (int) $month;
        $day = (int) $day;
        $year = (int) $this->now->format('Y');

        for ($candidate = $year; $candidate <= $year + 4; $candidate++) {
            if (!checkdate($month, $day, $candidate)) {
                continue;
            }
            $date = sprintf('%04d-%02d-%02d', $candidate, $month, $day);
            if (new DateTimeImmutable("{$date} {$time}") > $this->now) {
                return $date;
            }
        }
        throw new DashboardException('Choose a valid date.', 422);
    }

    /** @param list<string> $allowed */
    private function slot(array $input, array $allowed): string
    {
        $time = $this->string($input, 'time');
        if (!in_array($time, $allowed, true)) {
            throw new DashboardException('Select a time.', 422);
        }
        return $time;
    }

    private function positiveInt(array $input, string $key, string $message): int
    {
        $value = $this->string($input, $key);
        if (preg_match('/^[1-9]\d{0,9}$/', $value) !== 1) {
            throw new DashboardException($message, 422);
        }
        return (int) $value;
    }

    private function text(array $input, string $key, int $max, string $label, bool $required = true): string
    {
        $value = $this->string($input, $key);
        if (($required && $value === '') || mb_strlen($value) > $max) {
            throw new DashboardException("{$label} is required and must be at most {$max} characters.", 422);
        }
        return $value;
    }

    private function string(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    }
}
