<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\Department;
use App\Models\User;
use App\Modules\Auth\Domain\Exceptions\DepartmentDeactivatedException;
use App\Modules\Auth\Domain\Services\UserDepartmentAccessGuard;
use App\Modules\Departments\Application\DTOs\UpdateDepartmentDTO;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class UpdateDepartmentAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly UserDepartmentAccessGuard $userDepartmentAccessGuard = new UserDepartmentAccessGuard,
    ) {}

    /**
     * @throws DepartmentNotFoundException
     * @throws DepartmentDeactivatedException
     */
    public function execute(int $id, UpdateDepartmentDTO $dto, ?User $actor = null): Department
    {
        $department = $this->departmentRepository->findById($id);

        if (! $department) {
            throw new DepartmentNotFoundException;
        }

        $this->userDepartmentAccessGuard->assertCanAccessDepartment($actor, (int) $department->id);

        return $this->departmentRepository->update($department, $dto->toArray());
    }
}
