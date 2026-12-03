<?php

namespace App\Modules\Departments\Domain\Repositories;

use App\Models\Department;
use App\Modules\Departments\Application\DTOs\DepartmentFilterDTO;
use App\Modules\Departments\Application\DTOs\DepartmentStatsDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface DepartmentRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Department;

    public function findById(int $id): ?Department;

    public function paginate(DepartmentFilterDTO $filter): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Department $department, array $data): Department;

    public function deactivate(Department $department): Department;

    /**
     * @return array{department: Department, deactivated_users_count: int}
     */
    public function deactivateWithUsers(Department $department): array;

    public function countActiveUsers(Department $department): int;

    public function countInactiveUsers(Department $department): int;

    public function hasUser(Department $department, int $userId): bool;

    public function activate(Department $department): Department;

    /**
     * @return array{department: Department, activated_users_count: int}
     */
    public function activateWithUsers(Department $department): array;

    /**
     * @param  list<int>|null  $allowedDepartmentIds
     */
    public function getStats(?array $allowedDepartmentIds = null): DepartmentStatsDTO;

    /**
     * @param  list<int>|null  $allowedDepartmentIds
     */
    public function getUsersStats(?array $allowedDepartmentIds = null): Collection;

    /**
     * @param  list<int>|null  $allowedDepartmentIds
     */
    public function getAllWithUsers(?array $allowedDepartmentIds = null): Collection;
}
