<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\Department;
use App\Modules\Departments\Application\DTOs\UpdateDepartmentDTO;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class UpdateDepartmentAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
    ) {}

    /**
     * @throws DepartmentNotFoundException
     */
    public function execute(int $id, UpdateDepartmentDTO $dto): Department
    {
        $department = $this->departmentRepository->findById($id);

        if (! $department) {
            throw new DepartmentNotFoundException;
        }

        return $this->departmentRepository->update($department, $dto->toArray());
    }
}
