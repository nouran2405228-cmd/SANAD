<?php

declare(strict_types=1);

namespace Sanad\Models;

use DateTimeImmutable;

/**
 * Server-side validation. Returns an array of [form field => message code];
 * an empty array means the request is valid.
 */
class SignUpValidator
{
    private const BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
    private const SEXES = ['Female', 'Male'];
    private const MAX_AGE_YEARS = 120;

    public function __construct(private readonly UserRepository $repository)
    {
    }

    /** @return array<string, string> */
    public function validate(SignUpRequest $request): array
    {
        $checks = [
            'patientName' => $this->checkName($request),
            'email' => $this->checkEmail($request),
            'mobile' => $this->checkPhone($request),
            'role' => $request->role === null ? 'role_invalid' : null,
            'gender' => $this->checkSex($request),
            'birthDate' => $this->checkDateOfBirth($request),
            'bloodType' => $this->checkBloodType($request),
            'signupPassword' => $this->checkPassword($request),
            'staffDepartment' => $this->checkDepartment($request),
            'licenseId' => $this->checkLicense($request),
        ];

        return array_filter($checks, static fn (?string $code): bool => $code !== null);
    }

    private function checkName(SignUpRequest $request): ?string
    {
        $length = mb_strlen($request->fullName);
        $valid = $length >= 2 && $length <= 120
            && preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .'\-]*$/u", $request->fullName) === 1;

        return $valid ? null : 'name_invalid';
    }

    private function checkEmail(SignUpRequest $request): ?string
    {
        if (strlen($request->email) > 150 || filter_var($request->email, FILTER_VALIDATE_EMAIL) === false) {
            return 'email_invalid';
        }

        return $this->repository->emailExists($request->email) ? 'email_taken' : null;
    }

    private function checkPhone(SignUpRequest $request): ?string
    {
        if ($request->phoneNumber === null || !$this->repository->isValidPhoneNumber($request->phoneNumber)) {
            return 'phone_invalid';
        }

        return $this->repository->phoneExists($request->phoneNumber) ? 'phone_taken' : null;
    }

    private function checkPassword(SignUpRequest $request): ?string
    {
        $password = $request->password;
        $strong = strlen($password) >= 8
            && strlen($password) <= 72 // bcrypt only uses the first 72 bytes
            && preg_match('/[A-Z]/', $password) === 1
            && preg_match('/[a-z]/', $password) === 1
            && preg_match('/\d/', $password) === 1
            && preg_match('/[^A-Za-z0-9]/', $password) === 1;

        return $strong ? null : 'password_weak';
    }

    private function checkSex(SignUpRequest $request): ?string
    {
        if ($request->sex === '') {
            return $request->role === UserRole::Patient ? 'gender_invalid' : null;
        }

        return in_array($request->sex, self::SEXES, true) ? null : 'gender_invalid';
    }

    private function checkDateOfBirth(SignUpRequest $request): ?string
    {
        if ($request->dateOfBirth === null) {
            return null; // optional field
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $request->dateOfBirth);
        $today = new DateTimeImmutable('today');
        $oldest = $today->modify('-' . self::MAX_AGE_YEARS . ' years');

        $valid = $date !== false
            && $date->format('Y-m-d') === $request->dateOfBirth
            && $date <= $today
            && $date >= $oldest;

        return $valid ? null : 'dob_invalid';
    }

    private function checkBloodType(SignUpRequest $request): ?string
    {
        if ($request->bloodType === null) {
            return null; // optional field
        }

        return in_array($request->bloodType, self::BLOOD_TYPES, true) ? null : 'blood_invalid';
    }

    private function checkDepartment(SignUpRequest $request): ?string
    {
        if ($request->role !== UserRole::Doctor && $request->role !== UserRole::Nurse) {
            return null;
        }
        if ($request->departmentId !== null) {
            // Value chosen from the department dropdown (departments.department_id)
            return $this->repository->departmentExists($request->departmentId) ? null : 'department_unknown';
        }
        if ($request->departmentName === '') {
            return 'department_required';
        }

        return $this->repository->findDepartmentId($request->departmentName) === null
            ? 'department_unknown'
            : null;
    }

    private function checkLicense(SignUpRequest $request): ?string
    {
        if ($request->role === null || $request->role === UserRole::Patient) {
            return null;
        }
        if ($request->licenseId === '') {
            return 'license_required';
        }
        if (preg_match('/^[A-Za-z0-9\-_\/]{1,30}$/', $request->licenseId) !== 1) {
            return 'license_invalid';
        }

        return ($request->role === UserRole::Nurse && $this->repository->staffIdExists($request->licenseId))
            ? 'license_taken'
            : null;
    }
}
