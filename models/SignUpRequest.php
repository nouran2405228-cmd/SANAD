<?php

declare(strict_types=1);

namespace Sanad\Models;

/**
 * Data-transfer object built from the raw POST data. All text input is
 * sanitised here (tags stripped, control characters removed, whitespace
 * collapsed). Output escaping with htmlspecialchars() happens where data is
 * rendered, which avoids double-encoding values stored in the database.
 */
final class SignUpRequest
{
    /** form value => [UserRole, admin_role] */
    private const ROLE_MAP = [
        'patient' => [UserRole::Patient, null],
        'doctor' => [UserRole::Doctor, null],
        'nurse' => [UserRole::Nurse, null],
        'hospital_admin' => [UserRole::Admin, 'hospital_admin'],
        'hr_manager' => [UserRole::Admin, 'hr_manager'],
        'patient_access_manager' => [UserRole::Admin, 'patient_access_manager'],
    ];

    public function __construct(
        public readonly string $fullName,
        public readonly string $email,
        public readonly ?string $phoneNumber,
        public readonly string $password,
        public readonly ?UserRole $role,
        public readonly ?string $adminRole,
        public readonly string $sex,
        public readonly ?string $dateOfBirth,
        public readonly ?string $bloodType,
        public readonly string $departmentName,
        public readonly string $licenseId,
        public readonly ?int $departmentId = null
    ) {
    }

    /** @param array<string, mixed> $input Raw $_POST data. */
    public static function fromInput(array $input): self
    {
        $formRole = strtolower(self::clean($input['role'] ?? 'patient'));
        [$role, $adminRole] = self::ROLE_MAP[$formRole] ?? [null, null];

        $password = $input['signupPassword'] ?? '';

        return new self(
            self::clean($input['patientName'] ?? ''),
            strtolower(self::clean($input['email'] ?? '')),
            self::canonicalPhone($input['countryCode'] ?? '', $input['mobile'] ?? ''),
            is_string($password) ? $password : '', // never trim/alter passwords
            $role,
            $adminRole,
            ucfirst(strtolower(self::clean($input['gender'] ?? ''))),
            self::nullIfEmpty(self::clean($input['birthDate'] ?? '')),
            self::nullIfEmpty(strtoupper(self::clean($input['bloodType'] ?? ''))),
            self::clean($input['staffDepartment'] ?? ''),
            self::clean($input['licenseId'] ?? ''),
            self::positiveInt($input['departmentId'] ?? null)
        );
    }

    private static function clean(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $text = strip_tags((string) $value);
        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /** Returns a positive integer from a form value, or null when absent/invalid. */
    private static function positiveInt(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $text = trim((string) $value);

        return ($text !== '' && ctype_digit($text) && (int) $text > 0) ? (int) $text : null;
    }

    private static function nullIfEmpty(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    /** Builds "+<country code><national number without leading 0>". */
    private static function canonicalPhone(mixed $countryCode, mixed $mobile): ?string
    {
        $code = preg_replace('/\D/', '', self::clean($countryCode)) ?? '';
        $national = ltrim(preg_replace('/\D/', '', self::clean($mobile)) ?? '', '0');

        return ($code === '' || $national === '') ? null : '+' . $code . $national;
    }
}
