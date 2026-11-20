<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class GetAllActiveDepartmentsAction
{
    public function __construct(
        private DepartmentRepositoryInterface $departmentRepository
    )
    {}

    public function execute()
    {
        $department = $this->departmentRepository->getAllActive();
        return $department;
    }
}
