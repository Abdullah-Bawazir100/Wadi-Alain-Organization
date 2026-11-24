<?php

namespace App\Modules\Departments\Infrastructure\Repositories;

use App\Models\Department;
use App\Modules\Departments\Application\DTOs\DepartmentFilterDTO;
use App\Modules\Departments\Application\DTOs\DepartmentStatsDTO;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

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

    public function activate(Department $department): Department
    {
        $department->update(['is_active' => true]);

        return $department->refresh();
    }

    public function getStats(): DepartmentStatsDTO
    {
        $stats = Department::query()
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

    public function getUsersStats(): Collection
    {
        return Department::query()
            ->select(['id', 'name', 'is_active'])
            ->withCount('users')
            ->orderByDesc('users_count')
            ->orderBy('name')
            ->get();
    }
}
