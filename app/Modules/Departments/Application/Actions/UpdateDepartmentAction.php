<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class UpdateDepartmentAction
{
    public function __construct(
        private DepartmentRepositoryInterface $departmentRepository,
    )
    {}

    public function execute(int $id , array $data)
    {
        $department = $this->departmentRepository->findById($id);

        if(!$department)
            throw new DepartmentNotFoundException();

        return $this->departmentRepository->update($id , $data);
    }
}
