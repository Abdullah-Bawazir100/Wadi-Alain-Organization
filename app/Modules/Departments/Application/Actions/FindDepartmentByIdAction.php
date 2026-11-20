<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class FindDepartmentByIdAction
{
    public function __construct(
        private DepartmentRepositoryInterface $departmentRepository
    )
    {}

    public function execute(int $id)
    {
        $department = $this->departmentRepository->findById($id);

        if(!$department)
            throw new DepartmentNotFoundException();

        return $department;
    }
}
