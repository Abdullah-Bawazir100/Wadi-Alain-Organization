<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class GetAllDeactivateDepartmentsAction
{
    public function __construct(
        private DepartmentRepositoryInterface $departmentRepository
    )
    {}

    public function execute()
    {
        $department = $this->departmentRepository->getAllDeactivate();
        return $department;
    }
}
