<?php

namespace App\Modules\Departments\Infrastructure\Repositories;

use App\Models\Department;
use App\Modules\Departments\Application\DTOs\DepartmentFilterDTO;
use App\Modules\Departments\Application\DTOs\DepartmentStatsDTO;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class DepartmentRepositoryImplementation implements DepartmentRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Department
    {
        return Department::create($data);
    }

    public function findById(int $id): ?Department
    {
        return Department::find($id);
    }

    public function paginate(DepartmentFilterDTO $filter): LengthAwarePaginator
    {
        return Department::query()
            ->when(
                $filter->allowedDepartmentIds !== null,
                function (Builder $query) use ($filter): void {
                    if ($filter->allowedDepartmentIds === []) {
                        $query->whereRaw('1 = 0');

                        return;
                    }

                    $query->whereIn('departments.id', $filter->allowedDepartmentIds);
                }
            )
            ->when(
                $filter->status === DepartmentFilterDTO::STATUS_ACTIVE,
                fn (Builder $query) => $query->where('is_active', true)
            )
            ->when(
                $filter->status === DepartmentFilterDTO::STATUS_INACTIVE,
                fn (Builder $query) => $query->where('is_active', false)
            )
            ->when(
                $filter->search !== null,
                function (Builder $query) use ($filter) {
                    $term = '%'.$filter->search.'%';

                    $query->where(function (Builder $subQuery) use ($term) {
                        $subQuery->where('name', 'like', $term)
                            ->orWhere('description', 'like', $term);
                    });
                }
            )
            ->latest('id')
            ->paginate($filter->perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Department $department, array $data): Department
    {
        if ($data !== []) {
            $department->update($data);
        }

        return $department->refresh();
    }

    public function deactivate(Department $department): Department
    {
        $department->update(['is_active' => false]);

        return $department->refresh();
    }

    /**
     * @return array{department: Department, deactivated_users_count: int}
     */
    public function deactivateWithUsers(Department $department): array
    {
        return DB::transaction(function () use ($department): array {
            $activeUserIds = $department->users()
                ->wherePivot('is_active', true)
                ->pluck('users.id')
                ->all();

            $department->update(['is_active' => false]);

            if ($activeUserIds !== []) {
                DB::table('departments_users')
                    ->where('department_id', $department->id)
                    ->whereIn('user_id', $activeUserIds)
                    ->update([
                        'is_active' => false,
                        'updated_at' => now(),
                    ]);
            }

            return [
                'department' => $department->refresh(),
                'deactivated_users_count' => count($activeUserIds),
            ];
        });
    }

    public function countActiveUsers(Department $department): int
    {
        return $department->users()->wherePivot('is_active', true)->count();
    }

    public function countInactiveUsers(Department $department): int
    {
        return $department->users()->wherePivot('is_active', false)->count();
    }

    public function hasUser(Department $department, int $userId): bool
    {
        return $department->users()->where('users.id', $userId)->exists();
    }

    public function activate(Department $department): Department
    {
        $department->update(['is_active' => true]);

        return $department->refresh();
    }

    /**
     * @return array{department: Department, activated_users_count: int}
     */
    public function activateWithUsers(Department $department): array
    {
        return DB::transaction(function () use ($department): array {
            $inactiveUserIds = $department->users()
                ->wherePivot('is_active', false)
                ->pluck('users.id')
                ->all();

            $department->update(['is_active' => true]);

            if ($inactiveUserIds !== []) {
                DB::table('departments_users')
                    ->where('department_id', $department->id)
                    ->whereIn('user_id', $inactiveUserIds)
                    ->update([
                        'is_active' => true,
                        'updated_at' => now(),
                    ]);
            }

            return [
                'department' => $department->refresh(),
                'activated_users_count' => count($inactiveUserIds),
            ];
        });
    }

    /**
     * @param  list<int>|null  $allowedDepartmentIds
     */
    public function getStats(?array $allowedDepartmentIds = null): DepartmentStatsDTO
    {
        if ($allowedDepartmentIds === []) {
            return new DepartmentStatsDTO(total: 0, active: 0, inactive: 0);
        }

        $stats = Department::query()
            ->when(
                $allowedDepartmentIds !== null,
                fn (Builder $query) => $query->whereIn('departments.id', $allowedDepartmentIds)
            )
            ->selectRaw('
                COUNT(*) as total,
                COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) as active,
                COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) as inactive
            ')
            ->first();

        return new DepartmentStatsDTO(
            total: (int) ($stats->total ?? 0),
            active: (int) ($stats->active ?? 0),
            inactive: (int) ($stats->inactive ?? 0),
        );
    }

    /**
     * @param  list<int>|null  $allowedDepartmentIds
     */
    public function getUsersStats(?array $allowedDepartmentIds = null): Collection
    {
        if ($allowedDepartmentIds === []) {
            return new Collection;
        }

        return Department::query()
            ->when(
                $allowedDepartmentIds !== null,
                fn (Builder $query) => $query->whereIn('departments.id', $allowedDepartmentIds)
            )
            ->select(['id', 'name', 'is_active'])
            ->withCount('users')
            ->orderByDesc('users_count')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  list<int>|null  $allowedDepartmentIds
     */
    public function getAllWithUsers(?array $allowedDepartmentIds = null): Collection
    {
        if ($allowedDepartmentIds === []) {
            return new Collection;
        }

        return Department::query()
            ->when(
                $allowedDepartmentIds !== null,
                fn (Builder $query) => $query->whereIn('departments.id', $allowedDepartmentIds)
            )
            ->with([
                'users' => fn ($query) => $query->orderByDesc('users.id'),
            ])
            ->withCount('users')
            ->latest('id')
            ->get();
    }
}
