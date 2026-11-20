<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class CountDepartmentsAction
{
    public function __construct(
        private DepartmentRepositoryInterface $departmentRepository
    )
    {}

    public function execute()
    {
        $department = $this->departmentRepository->countDepartments();
        return $department;
    }
}
