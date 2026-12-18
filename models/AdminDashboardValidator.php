<?php

declare(strict_types=1);

namespace Sanad\Models;

final class AdminDashboardValidator
{
    private const SHIFTS = ['Morning', 'Evening', 'Night', 'Unassigned'];
    private const RESOURCE_CATEGORIES = ['tests', 'scans', 'surgery'];
    private const INVENTORY_CATEGORIES = ['Medication', 'Surgical supply', 'PPE', 'Laboratory'];

    /**
     * @param array<string, mixed> $input
     * @return array<string, string|int|float|bool|null>
     */
    public function validate(string $type, array $input): array
    {
        return match ($type) {
            'staff' => [
                'name' => $this->text($input, 'name', 120),
                'position' => $this->text($input, 'position', 60),
                'clinic' => $this->text($input, 'clinic', 120),
                'shift' => $this->enum($input, 'shift', self::SHIFTS),
                'active' => $this->boolean($input, 'active'),
            ],
            'department' => [
                'name' => $this->text($input, 'name', 100),
                'arName' => $this->text($input, 'arName', 120, false),
                'lead' => $this->text($input, 'lead', 120),
                'clinic' => $this->text($input, 'clinic', 120),
                'status' => $this->enum($input, 'status', ['active', 'archived']),
            ],
            'doctor' => [
                'name' => $this->text($input, 'name', 120),
                'arName' => $this->text($input, 'arName', 120, false),
                'departmentId' => $this->positiveInt($input, 'departmentId'),
                'specialty' => $this->text($input, 'specialty', 100),
                'title' => $this->text($input, 'title', 80),
                'clinic' => $this->text($input, 'clinic', 120),
                'fee' => $this->decimal($input, 'fee'),
                'active' => $this->boolean($input, 'active'),
            ],
            'resource' => [
                'name' => $this->text($input, 'name', 120),
                'arName' => $this->text($input, 'arName', 160, false),
                'category' => $this->enum($input, 'category', self::RESOURCE_CATEGORIES),
                'price' => $this->decimal($input, 'price'),
                'duration' => $this->text($input, 'duration', 40),
                'clinic' => $this->text($input, 'clinic', 120),
                'preparation' => $this->text($input, 'preparation', 300),
            ],
            'inventory' => [
                'name' => $this->text($input, 'name', 120),
                'category' => $this->enum($input, 'category', self::INVENTORY_CATEGORIES),
                'quantity' => $this->nonNegativeInt($input, 'quantity'),
                'threshold' => $this->nonNegativeInt($input, 'threshold'),
            ],
            default => throw new DashboardException('Invalid resource type.', 422),
        };
    }

    /** @param array<string, mixed> $input */
    public function id(array $input, string $key = 'id', bool $allowZero = false): int
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) && !is_int($value)) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $allowZero ? 0 : 1]]);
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
    private function positiveInt(array $input, string $key): int
    {
        $id = $this->id($input, $key);
        return $id;
    }

    /** @param array<string, mixed> $input */
    private function nonNegativeInt(array $input, string $key): int
    {
        $value = $input[$key] ?? null;
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^\d+$/', (string) $value)) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }

        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
        if ($number === false) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }

        return $number;
    }

    /** @param array<string, mixed> $input */
    private function decimal(array $input, string $key): float
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }
        $text = is_string($value) ? trim($value) : (string) $value;
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $text)
            || (float) $value < 0
            || (float) $value > 99999999.99
        ) {
            throw new DashboardException("Invalid value for {$key}.", 422);
        }

        return round((float) $value, 2);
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
