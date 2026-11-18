<?php

namespace App\Modules\Departments\Infrastructure\Repositories;
use App\Models\Department;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class DepartmentRepositoryImplementation implements DepartmentRepositoryInterface
{
    public function create(array $data): Department
    {
        return Department::create($data);
    }
}
