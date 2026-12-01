<?php

namespace App\Modules\Users\Infrastructure\Repositories;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Users\Application\DTOs\UserFilterDTO;
use App\Modules\Users\Application\DTOs\UserStatsDTO;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class UserRepositoryImplementation implements UserRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $departmentIds
     * @param  list<int>  $roleIds
     */
    public function create(array $data, array $departmentIds = [], array $roleIds = []): User
    {
        return DB::transaction(function () use ($data, $departmentIds, $roleIds): User {
            $user = User::create($data);

            if ($departmentIds !== []) {
                $pivotData = array_fill_keys($departmentIds, ['is_active' => true]);
                $user->departments()->attach($pivotData);
            }

            if ($roleIds !== []) {
                $roles = Role::query()
                    ->where('guard_name', SystemPermission::GUARD)
                    ->whereIn('id', $roleIds)
                    ->get();
                $user->syncRoles($roles);
            }

            return $user->load(['departments', 'roles.permissions', 'permissions']);
        });
    }

    public function findById(int $id): ?User
    {
        return User::query()
            ->with(['departments', 'roles.permissions', 'permissions'])
            ->find($id);
    }

    public function paginate(UserFilterDTO $filter): LengthAwarePaginator
    {
        return User::query()
            ->with(['departments', 'roles'])
            ->when(
                $filter->status === UserFilterDTO::STATUS_ACTIVE,
                fn (Builder $query) => $query->where('is_active', true)
            )
            ->when(
                $filter->status === UserFilterDTO::STATUS_INACTIVE,
                fn (Builder $query) => $query->where('is_active', false)
            )
            ->when(
                $filter->departmentId !== null,
                fn (Builder $query) => $query->whereHas(
                    'departments',
                    fn (Builder $deptQuery) => $deptQuery->where('departments.id', $filter->departmentId)
                )
            )
            ->when(
                $filter->search !== null,
                function (Builder $query) use ($filter) {
                    $term = '%'.$filter->search.'%';

                    $query->where(function (Builder $subQuery) use ($term) {
                        $subQuery->where('name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('user_name', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    });
                }
            )
            ->latest('id')
            ->paginate($filter->perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>|null  $departmentIds
     * @param  list<int>|null  $roleIds
     */
    public function update(User $user, array $data, ?array $departmentIds = null, ?array $roleIds = null): User
    {
        return DB::transaction(function () use ($user, $data, $departmentIds, $roleIds): User {
            if ($data !== []) {
                $user->update($data);
            }

            if ($departmentIds !== null) {
                $existingPivotMap = $user->departments()
                    ->pluck('departments_users.is_active', 'departments.id')
                    ->all();

                $syncPayload = [];
                foreach ($departmentIds as $departmentId) {
                    $syncPayload[$departmentId] = [
                        'is_active' => array_key_exists($departmentId, $existingPivotMap)
                            ? (bool) $existingPivotMap[$departmentId]
                            : true,
                    ];
                }

                $user->departments()->sync($syncPayload);
            }

            if ($roleIds !== null) {
                $roles = $roleIds !== []
                    ? Role::query()
                        ->where('guard_name', SystemPermission::GUARD)
                        ->whereIn('id', $roleIds)
                        ->get()
                    : collect();
                $user->syncRoles($roles);
                $user->syncPermissions([]);
                $user->withoutActivityLogging(
                    fn () => $user->update([
                        'custom_role_name' => null,
                        'has_custom_permissions' => false,
                    ])
                );
            }

            return $user->refresh()->load(['departments', 'roles.permissions', 'permissions']);
        });
    }

    public function deactivate(User $user): User
    {
        $user->update(['is_active' => false]);
        $user->tokens()->delete();

        return $user->refresh()->load(['departments', 'roles.permissions', 'permissions']);
    }

    public function activate(User $user): User
    {
        $user->update(['is_active' => true]);

        return $user->refresh()->load(['departments', 'roles.permissions', 'permissions']);
    }

    public function getStats(): UserStatsDTO
    {
        $stats = User::query()
            ->selectRaw('
                COUNT(*) as total,
                COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) as active,
                COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) as inactive
            ')
            ->first();

        return new UserStatsDTO(
            total: (int) ($stats->total ?? 0),
            active: (int) ($stats->active ?? 0),
            inactive: (int) ($stats->inactive ?? 0),
        );
    }
}
