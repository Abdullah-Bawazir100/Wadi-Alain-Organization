<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\Department;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class FindDepartmentByIdAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
    ) {}

    /**
     * @throws DepartmentNotFoundException
     */
    public function execute(int $id): Department
    {
        $department = $this->departmentRepository->findById($id);

        if (! $department) {
            throw new DepartmentNotFoundException;
        }

        return $department;
    }
}
