<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;

/**
 * All SQL lives here. Every query uses PDO prepared statements with bound
 * parameters, which protects against SQL injection.
 */
class UserRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function emailExists(string $email): bool
    {
        return $this->exists('SELECT 1 FROM users WHERE email = :value LIMIT 1', $email);
    }

    public function phoneExists(string $phone, ?int $excludeUserId = null): bool
    {
        if ($excludeUserId !== null) {
            $statement = $this->pdo->prepare(
                'SELECT 1 FROM users WHERE phone_number = :value AND user_id <> :user_id LIMIT 1'
            );
            $statement->execute(['value' => $phone, 'user_id' => $excludeUserId]);

            return $statement->fetchColumn() !== false;
        }

        return $this->exists('SELECT 1 FROM users WHERE phone_number = :value LIMIT 1', $phone);
    }

    public function isValidPhoneNumber(string $phone): bool
    {
        return preg_match('/^\+\d{8,15}$/', $phone) === 1;
    }

    public function staffIdExists(string $staffId): bool
    {
        return $this->exists('SELECT 1 FROM nurses WHERE staff_id = :value LIMIT 1', $staffId);
    }

    public function medicalRecordNumberExists(string $mrn): bool
    {
        return $this->exists('SELECT 1 FROM patients WHERE medical_record_number = :value LIMIT 1', $mrn);
    }

    public function findDepartmentId(string $name): ?int
    {
        $statement = $this->pdo->prepare(
            "SELECT department_id FROM departments WHERE name = :name AND status = 'ACTIVE' LIMIT 1"
        );
        $statement->execute(['name' => $name]);
        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * Active departments for the sign-up dropdown.
     *
     * @return list<array{department_id: int, name: string}>
     */
    public function listActiveDepartments(): array
    {
        $rows = $this->pdo
            ->query("SELECT department_id, name FROM departments WHERE status = 'ACTIVE' ORDER BY name")
            ->fetchAll();

        return array_map(
            static fn (array $row): array => [
                'department_id' => (int) $row['department_id'],
                'name' => (string) $row['name'],
            ],
            $rows
        );
    }

    public function departmentExists(int $departmentId): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT 1 FROM departments WHERE department_id = :id AND status = 'ACTIVE' LIMIT 1"
        );
        $statement->execute(['id' => $departmentId]);

        return $statement->fetchColumn() !== false;
    }

    public function insertUser(
        string $fullName,
        string $email,
        ?string $phone,
        string $passwordHash,
        UserRole $role,
        string $status,
        ?string $licenseNumber = null,
        string $approvalStatus = 'approved'
    ): int {
        $statement = $this->pdo->prepare(
            'INSERT INTO users (full_name, email, phone_number, license_number, password_hash, role, account_status, approval_status)
             VALUES (:full_name, :email, :phone, :license, :hash, :role, :status, :approval)'
        );
        $statement->execute([
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'hash' => $passwordHash,
            'role' => $role->value,
            'status' => $status,
            'license' => $licenseNumber,
            'approval' => $approvalStatus,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Account data needed by the login check.
     *
     * @return array<string, mixed>|null
     */
    public function findForLogin(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.user_id, u.full_name, u.password_hash, u.role, u.account_status, u.approval_status, a.admin_role
               FROM users u
          LEFT JOIN admins a ON a.user_id = u.user_id
              WHERE u.email = :email
              LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    public function insertPatient(int $userId, ?string $dob, ?string $sex, ?string $bloodType, string $mrn): void
    {
        $this->pdo->prepare(
            'INSERT INTO patients (user_id, date_of_birth, sex, blood_type, medical_record_number)
             VALUES (:id, :dob, :sex, :blood, :mrn)'
        )->execute([
            'id' => $userId,
            'dob' => $dob,
            'sex' => $sex === '' ? null : $sex,
            'blood' => $bloodType,
            'mrn' => $mrn,
        ]);
    }

    public function insertDoctor(int $userId, int $departmentId): void
    {
        $this->pdo->prepare(
            'INSERT INTO doctors (user_id, department_id) VALUES (:id, :department)'
        )->execute(['id' => $userId, 'department' => $departmentId]);
    }

    public function insertNurse(int $userId, int $departmentId, string $staffId): void
    {
        $this->pdo->prepare(
            'INSERT INTO nurses (user_id, department_id, staff_id) VALUES (:id, :department, :staff)'
        )->execute(['id' => $userId, 'department' => $departmentId, 'staff' => $staffId]);
    }

    public function insertAdmin(int $userId, string $adminRole): void
    {
        $this->pdo->prepare(
            'INSERT INTO admins (user_id, admin_role) VALUES (:id, :admin_role)'
        )->execute(['id' => $userId, 'admin_role' => $adminRole]);
    }

    private function exists(string $sql, string $value): bool
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute(['value' => $value]);

        return $statement->fetchColumn() !== false;
    }
}
