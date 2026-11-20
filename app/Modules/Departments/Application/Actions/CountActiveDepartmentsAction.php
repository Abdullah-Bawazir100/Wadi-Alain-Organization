<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class CountActiveDepartmentsAction
{
    public function __construct(
        private DepartmentRepositoryInterface $departmentRepository
    )
    {}

    public function execute()
    {
        $department = $this->departmentRepository->countActiveDepartments();
        return $department;
    }
}
