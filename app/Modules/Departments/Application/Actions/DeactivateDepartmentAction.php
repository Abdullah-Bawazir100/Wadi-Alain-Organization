<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\Department;
use App\Modules\Departments\Domain\Exceptions\DepartmentAlreadyDeactivateException;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class DeactivateDepartmentAction
{
    public function __construct(
        private DepartmentRepositoryInterface $departmentRepository
    )
    {}

    public function execute(int $id): Department
    {
        $department = $this->departmentRepository->findById($id);
        if(!$department)
            throw new DepartmentNotFoundException();

        if(!$department->isActive)
            throw new DepartmentAlreadyDeactivateException();

        return $this->departmentRepository->deactivate($id);
    }
}
