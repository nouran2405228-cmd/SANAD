<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;
use PDOException;
use Throwable;

/**
 * DESIGN PATTERN #2 - FACTORY
 *
 * Callers never decide which tables to fill. They hand over a SignUpRequest
 * and UserFactory::create() builds the parent `users` row and the matching
 * role-specific child row (patients / doctors / nurses / admins) inside ONE
 * database transaction: either everything is saved or nothing is.
 *
 * To support a new role, add a case to UserRole and one arm to the match()
 * expression in create().
 */
class UserFactory
{
    private const MRN_ATTEMPTS = 10;

    public function __construct(
        private readonly PDO $pdo,
        private readonly UserRepository $repository
    ) {
    }

    /**
     * @throws DuplicateUserException when a UNIQUE constraint is violated
     * @throws RegistrationException for any other failure (after rollback)
     */
    public function create(SignUpRequest $request): User
    {
        $role = $request->role ?? throw new RegistrationException('role_invalid');
        $status = $role->requiresApproval() ? 'INACTIVE' : 'ACTIVE';
        $approval = $role->requiresApproval() ? 'pending' : 'approved';
        $license = ($role->requiresApproval() && $request->licenseId !== '') ? $request->licenseId : null;

        try {
            $this->pdo->beginTransaction();

            // Parent record (always created)
            $userId = $this->repository->insertUser(
                $request->fullName,
                $request->email,
                $request->phoneNumber,
                password_hash($request->password, PASSWORD_DEFAULT),
                $role,
                $status,
                $license,
                $approval
            );

            // Child record chosen by the Factory according to the role
            match ($role) {
                UserRole::Patient => $this->createPatient($userId, $request),
                UserRole::Doctor => $this->createDoctor($userId, $request),
                UserRole::Nurse => $this->createNurse($userId, $request),
                UserRole::Admin => $this->createAdmin($userId, $request),
            };

            $this->pdo->commit();
        } catch (PDOException $exception) {
            $this->rollBack();

            if ($exception->getCode() === '23000') { // integrity constraint violation
                throw new DuplicateUserException('email_taken', $exception);
            }

            throw new RegistrationException('server_error', $exception);
        } catch (Throwable $exception) {
            $this->rollBack();

            throw $exception;
        }

        return new User($userId, $request->fullName, $role, $status);
    }

    private function createPatient(int $userId, SignUpRequest $request): void
    {
        $this->repository->insertPatient(
            $userId,
            $request->dateOfBirth,
            $request->sex,
            $request->bloodType,
            $this->generateMedicalRecordNumber()
        );
    }

    private function createDoctor(int $userId, SignUpRequest $request): void
    {
        $departmentId = $request->departmentId !== null
            ? $this->resolveDepartmentId($request->departmentId) // id picked in the dropdown
            : $this->resolveDepartment($request->departmentName); // legacy: typed name

        $this->repository->insertDoctor($userId, $departmentId);
    }

    private function createNurse(int $userId, SignUpRequest $request): void
    {
        $this->repository->insertNurse(
            $userId,
            $request->departmentId !== null
                ? $this->resolveDepartmentId($request->departmentId) // id picked in the dropdown
                : $this->resolveDepartment($request->departmentName), // legacy: typed name
            $request->licenseId
        );
    }

    private function createAdmin(int $userId, SignUpRequest $request): void
    {
        $this->repository->insertAdmin($userId, $request->adminRole ?? 'hospital_admin');
    }

    private function resolveDepartmentId(int $departmentId): int
    {
        if (!$this->repository->departmentExists($departmentId)) {
            throw new RegistrationException('department_unknown');
        }

        return $departmentId;
    }

    private function resolveDepartment(string $name): int
    {
        return $this->repository->findDepartmentId($name)
            ?? throw new RegistrationException('department_unknown');
    }

    /** Generates a unique number such as MRN-20261206-A3F9. */
    private function generateMedicalRecordNumber(): string
    {
        for ($attempt = 0; $attempt < self::MRN_ATTEMPTS; $attempt++) {
            $mrn = sprintf('MRN-%s-%s', date('Ymd'), strtoupper(bin2hex(random_bytes(2))));
            if (!$this->repository->medicalRecordNumberExists($mrn)) {
                return $mrn;
            }
        }

        throw new RegistrationException('server_error');
    }

    private function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
