<?php
declare(strict_types=1);
namespace Sanad\Models;

/** Strategy: each vital validates itself. make() is the factory. */
abstract class VitalReading
{
    public function __construct(private readonly string $type) {}

    public function type(): string
    {
        return $this->type;
    }

    /** @return array<string, int|float|string> */
    abstract public function validate(array $input): array;

    public static function make(string $type): self
    {
        return match ($type) {
            'bp' => new NumericVital('bp', ['systolic' => [50, 260, 0], 'diastolic' => [30, 160, 0]]),
            'weight' => new NumericVital('weight', ['weight' => [1, 400, 1]]),
            'hr' => new NumericVital('hr', ['hr' => [20, 300, 0]]),
            'temp' => new NumericVital('temp', ['temp' => [30, 45, 1]]),
            'blood' => new BloodTypeVital('blood'),
            default => throw new DashboardException('Unknown vital type.', 422),
        };
    }
}

final class NumericVital extends VitalReading
{
    /** @param array<string, array{int,int,int}> $fields name => [min, max, decimals] */
    public function __construct(string $type, private readonly array $fields)
    {
        parent::__construct($type);
    }

    public function validate(array $input): array
    {
        $values = [];
        foreach ($this->fields as $name => [$min, $max, $decimals]) {
            $raw = $input[$name] ?? null;
            if (!is_numeric($raw) || $raw < $min || $raw > $max || ($decimals === 0 && (float) $raw !== floor((float) $raw))) {
                throw new DashboardException("Invalid value for {$name}.", 422);
            }
            $values[$name] = $decimals ? round((float) $raw, $decimals) : (int) $raw;
        }
        if ($this->type() === 'bp' && $values['systolic'] <= $values['diastolic']) {
            throw new DashboardException('Systolic pressure must be higher than diastolic pressure.', 422);
        }
        return $values;
    }
}

final class BloodTypeVital extends VitalReading
{
    private const TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    public function validate(array $input): array
    {
        $blood = $input['blood'] ?? null;
        if (!in_array($blood, self::TYPES, true)) {
            throw new DashboardException('Please select a valid blood type.', 422);
        }
        return ['blood' => $blood];
    }
}
