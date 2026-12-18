<?php

declare(strict_types=1);

namespace Sanad\Models;

/** Validates and sanitises every value that reaches the HR Manager procedures. */
final class HrManagerValidator
{
    public const SHIFTS = ['Morning', 'Evening', 'Night', 'Unassigned'];

    private const DEFAULT_LIMIT = 500;
    private const MAX_LIMIT = 1000;

    /**
     * @param array<string, mixed> $input
     * @return array{name:string, position:string, clinic:string, shift:string, active:bool}
     */
    public function staff(array $input): array
    {
        return [
            'name' => $this->text($input, 'name', 120),
            'position' => $this->text($input, 'position', 60),
            'clinic' => $this->text($input, 'clinic', 120),
            'shift' => $this->enum($input, 'shift', self::SHIFTS),
            'active' => $this->boolean($input, 'active'),
        ];
    }

    /**
     * Nurse profile.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function nurse(array $input): array
    {
        return [
            'name' => $this->text($input, 'name', 120),
            'position' => $this->text($input, 'position', 60),
            'departmentId' => $this->id($input, 'departmentId'),
            'shift' => $this->enum($input, 'shift', self::SHIFTS),
            'active' => $this->boolean($input, 'active'),
        ];
    }

    /**
     * Doctor profile.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function doctor(array $input): array
    {
        return [
            'name' => $this->text($input, 'name', 120),
            'arName' => $this->text($input, 'arName', 120, false),
            'departmentId' => $this->id($input, 'departmentId'),
            'specialty' => $this->text($input, 'specialty', 100),
            'title' => $this->text($input, 'title', 80),
            'clinic' => $this->text($input, 'clinic', 120),
            'fee' => $this->decimal($input, 'fee'),
            'active' => $this->boolean($input, 'active'),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{name:string, arName:string, lead:string, clinic:string, status:string}
     */
    public function department(array $input): array
    {
        return [
            'name' => $this->text($input, 'name', 100),
            'arName' => $this->text($input, 'arName', 120, false),
            'lead' => $this->text($input, 'lead', 120),
            'clinic' => $this->text($input, 'clinic', 120),
            'status' => $this->enum($input, 'status', ['active', 'archived']),
        ];
    }

    /**
     * Query-string filters for the staff directory.
     *
     * @param array<string, mixed> $query
     * @return array{search:?string, shift:?string, active:?int, limit:int, offset:int}
     */
    public function staffFilters(array $query): array
    {
        $search = $this->text($query, 'search', 120, false);
        $shift = is_string($query['shift'] ?? null) ? trim($query['shift']) : '';
        if ($shift !== '' && !in_array($shift, self::SHIFTS, true)) {
            throw new DashboardException('Invalid value for shift.', 422);
        }

        $active = is_string($query['active'] ?? null) ? strtolower(trim($query['active'])) : 'all';
        $activeFilter = match ($active) {
            '', 'all' => null,
            '1', 'true' => 1,
            '0', 'false' => 0,
            default => throw new DashboardException('Invalid value for active.', 422),
        };

        return [
            // % and _ typed by the user are matched literally, not as wildcards.
            'search' => $search === '' ? null : addcslashes($search, '\\%_'),
            'shift' => $shift === '' ? null : $shift,
            'active' => $activeFilter,
            'limit' => $this->intInRange($query, 'limit', 1, self::MAX_LIMIT, self::DEFAULT_LIMIT),
            'offset' => $this->intInRange($query, 'offset', 0, 1000000, 0),
        ];
    }

    /** @param array<string, mixed> $input */
    public function id(array $input, string $key = 'id'): int
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) && !is_int($value)) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $allowed
     */
    private function enum(array $input, string $key, array $allowed): string
    {
        $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        if (!in_array($value, $allowed, true)) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }

        return $value;
    }

    /** @param array<string, mixed> $input */
    private function text(array $input, string $key, int $maxLength, bool $required = true): string
    {
        $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        if (
            ($required && $value === '')
            || !mb_check_encoding($value, 'UTF-8')
            || preg_match('/[\x00-\x1F\x7F]/', $value) === 1
            || mb_strlen($value) > $maxLength
        ) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }

        return $value;
    }

    /** @param array<string, mixed> $input */
    private function decimal(array $input, string $key): float
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }
        $text = is_string($value) ? trim($value) : (string) $value;
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $text) !== 1 || (float) $text > 99999999.99) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }

        return round((float) $text, 2);
    }

    /** @param array<string, mixed> $input */
    private function intInRange(array $input, string $key, int $min, int $max, int $default): int
    {
        if (!isset($input[$key]) || $input[$key] === '') {
            return $default;
        }
        $value = filter_var($input[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($value === false) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }

        return $value;
    }

    /** @param array<string, mixed> $input */
    private function boolean(array $input, string $key): bool
    {
        $value = $input[$key] ?? null;
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value === 1;
        }
        if (is_string($value)) {
            return match (strtolower(trim($value))) {
                '1', 'true', 'on' => true,
                '0', 'false', 'off' => false,
                default => throw new DashboardException("Invalid value for {$key}.", 422),
            };
        }
        throw new DashboardException("Invalid value for {$key}.", 422);
    }
}
