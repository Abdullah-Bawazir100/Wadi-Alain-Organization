<?php

namespace App\Modules\Departments\Domain\Repositories;
use App\Models\Department;

interface DepartmentRepositoryInterface
{
    public function create(array $data): Department;
}
