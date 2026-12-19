<?php
//hr manager//
declare(strict_types=1);

namespace Sanad\Models;

/**
 * Business layer between the controller and the repository: validates input,
 * applies the HR rules and returns plain arrays ready to be JSON-encoded.
 */
final class HrManagerService
{
    public function __construct(
        private readonly HrManagerRepository $repository,
        private readonly HrManagerValidator $validator
    ) {
    }

    /** @return array<string,int> */
    public function overview(): array
    {
        return $this->repository->overview();
    }

    /** @return list<array<string,mixed>> */
    public function menu(): array
    {
        return $this->repository->menu();
    }

    /** @return list<array<string,mixed>> */
    public function staffRequests(): array
    {
        return $this->repository->staffRequests();
    }

    /**
     * @param array<string,mixed> $input
     * @return array{id:int, approval_status:string, account_status:string}
     */
    public function decideStaffRequest(array $input, string $decision, AdminIdentity $actor): array
    {
        return $this->repository->decideStaffRequest($this->validator->id($input, 'request_id'), $decision, $actor->userId);
    }

    /**
     * @param array<string,mixed> $query
     * @return list<array<string,mixed>>
     */
    public function staffList(array $query): array
    {
        return $this->repository->staffList($this->validator->staffFilters($query));
    }

    /** @param array<string,mixed> $query @return array<string,mixed> */
    public function staffMember(array $query): array
    {
        return $this->repository->staffMember($this->validator->id($query));
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createStaff(array $input): array
    {
        return $this->repository->createStaff($this->validator->staff($input));
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function updateStaff(array $input): array
    {
        return $this->repository->updateStaff($this->validator->id($input), $this->validator->staff($input));
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function toggleStaffActive(array $input): array
    {
        return $this->repository->toggleStaffActive($this->validator->id($input));
    }

    /** @param array<string,mixed> $input */
    public function deleteStaff(array $input): void
    {
        $this->repository->deleteStaff($this->validator->id($input));
    }

    /** @return list<array<string,mixed>> */
    public function doctors(): array
    {
        return $this->repository->doctors();
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createDoctor(array $input): array
    {
        return $this->repository->createDoctor($this->validator->doctor($input));
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function updateDoctor(array $input): array
    {
        return $this->repository->updateDoctor($this->validator->id($input), $this->validator->doctor($input));
    }

    /** @param array<string,mixed> $input */
    public function deleteDoctor(array $input): void
    {
        $this->repository->deleteDoctor($this->validator->id($input));
    }

    /** @return list<array<string,mixed>> */
    public function nurses(): array
    {
        return $this->repository->nurses();
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createNurse(array $input): array
    {
        return $this->repository->createNurse($this->validator->nurse($input));
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function updateNurse(array $input): array
    {
        return $this->repository->updateNurse($this->validator->id($input), $this->validator->nurse($input));
    }

    /** @param array<string,mixed> $input */
    public function deleteNurse(array $input): void
    {
        $this->repository->deleteNurse($this->validator->id($input));
    }

    /** @return list<array<string,mixed>> */
    public function departments(): array
    {
        return $this->repository->departments();
    }

    /** @param array<string,mixed> $input */
    public function createDepartment(array $input): int
    {
        return $this->repository->createDepartment($this->validator->department($input));
    }

    /** @return array<string,mixed> */
    public function analytics(): array
    {
        return $this->repository->analytics();
    }
}
