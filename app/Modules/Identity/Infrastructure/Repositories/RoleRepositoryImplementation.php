<?php

namespace App\Modules\Identity\Infrastructure\Repositories;

use App\Models\User;
use App\Modules\Identity\Application\DTOs\RoleFilterDTO;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleRepositoryImplementation implements RoleRepositoryInterface
{
    /**
     * @return Collection<int, Permission>
     */
    public function allPermissions(): Collection
    {
        return Permission::query()
            ->where('guard_name', SystemPermission::GUARD)
            ->orderBy('id')
            ->get();
    }

    public function paginate(RoleFilterDTO $filter): LengthAwarePaginator
    {
        return Role::query()
            ->where('guard_name', SystemPermission::GUARD)
            ->with('permissions')
            ->withCount(['permissions', 'users'])
            ->when(
                $filter->search !== null,
                function (Builder $query) use ($filter): void {
                    $term = '%'.$filter->search.'%';

                    $query->where(function (Builder $subQuery) use ($term): void {
                        $subQuery->where('name', 'like', $term)
                            ->orWhere('label', 'like', $term)
                            ->orWhere('description', 'like', $term);
                    });
                }
            )
            ->orderByDesc('is_system')
            ->latest('id')
            ->paginate($filter->perPage);
    }

    public function findById(int $id): ?Role
    {
        return Role::query()
            ->where('guard_name', SystemPermission::GUARD)
            ->with('permissions')
            ->withCount(['permissions', 'users'])
            ->find($id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $permissions
     */
    public function create(array $data, array $permissions): Role
    {
        return DB::transaction(function () use ($data, $permissions): Role {
            /** @var Role $role */
            $role = Role::query()->create([
                ...$data,
                'guard_name' => SystemPermission::GUARD,
            ]);

            if ($permissions !== []) {
                $role->syncPermissions($permissions);
            }

            return $role->load('permissions')->loadCount(['permissions', 'users']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>|null  $permissions
     */
    public function update(Role $role, array $data, ?array $permissions = null): Role
    {
        return DB::transaction(function () use ($role, $data, $permissions): Role {
            if ($data !== []) {
                $role->update($data);
            }

            if ($permissions !== null) {
                $role->syncPermissions($permissions);
            }

            return $role->refresh()->load('permissions')->loadCount(['permissions', 'users']);
        });
    }

    public function countUsers(Role $role): int
    {
        $table = (string) config('permission.table_names.model_has_roles', 'model_has_roles');
        $pivotRole = (string) (config('permission.column_names.role_pivot_key') ?: 'role_id');

        return DB::table($table)
            ->where($pivotRole, $role->id)
            ->count();
    }

    public function delete(Role $role): void
    {
        $role->delete();
    }

    /**
     * @param  list<int>  $roleIds
     */
    public function syncUserRoles(User $user, array $roleIds): User
    {
        return DB::transaction(function () use ($user, $roleIds): User {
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

            return $user->refresh()->load(['departments', 'roles.permissions', 'permissions']);
        });
    }

    /**
     * @param  list<string>  $permissions
     */
    public function assignCustomPermissions(User $user, string $roleName, array $permissions): User
    {
        return DB::transaction(function () use ($user, $roleName, $permissions): User {
            $user->syncRoles([]);
            $user->syncPermissions($permissions);
            $user->withoutActivityLogging(
                fn () => $user->update([
                    'custom_role_name' => $roleName,
                    'has_custom_permissions' => true,
                ])
            );

            return $user->refresh()->load(['departments', 'roles.permissions', 'permissions']);
        });
    }
}
