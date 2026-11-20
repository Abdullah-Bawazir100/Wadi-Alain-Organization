<?php

namespace App\Modules\Departments\Domain\Repositories;
use App\Models\Department;
use Illuminate\Support\Collection;

interface DepartmentRepositoryInterface
{
    public function create(array $data): Department;
    public function findById(int $id): ?Department;
    public function getAllActive(): Collection;
    public function getAllDeactivate(): Collection;
    public function update(int $id , array $data): ?Department;
    public function deactivate(int $id): ?Department;
    public function countDepartments();
    public function countActiveDepartments();
    public function countDeactivateDepartments();
}
