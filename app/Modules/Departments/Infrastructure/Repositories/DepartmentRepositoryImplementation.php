<?php

namespace App\Modules\Departments\Infrastructure\Repositories;
use App\Models\Department;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Override;

class DepartmentRepositoryImplementation implements DepartmentRepositoryInterface
{
    public function create(array $data): Department
    {
        return Department::create($data);
    }

    public function update(int $id , array $data): ?Department
    {
        $department = Department::find($id) ?? null;
        $department->update($data);
        return $department->refresh();
    }

    public function findById(int $id): ?Department
    {
        return Department::find($id) ?? null;
    }

    public function getAllActive(): Collection
    {
        return Department::query()->where('isActive' , true)->get();
    }

    public function getAllDeactivate(): Collection
    {
        return Department::query()->where('isActive' , false)->get();
    }

    public function deactivate(int $id): ?Department
    {
        $department = Department::find($id) ?? null;
        $department->update([
            'isActive' => false
        ]);
        return $department->refresh();
    }

    public function countDepartments()
    {
        return Department::count();
    }
    public function countActiveDepartments()
    {
        return Department::query()->where('isActive' , true)->count();
    }
    public function countDeactivateDepartments()
    {
        return Department::query()->where('isActive' , false)->count();
    }
}
