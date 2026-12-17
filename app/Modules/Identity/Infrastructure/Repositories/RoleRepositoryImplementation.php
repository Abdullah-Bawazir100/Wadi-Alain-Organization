<?php

namespace App\Modules\Identity\Infrastructure\Repositories;

use App\Models\User;
use App\Modules\Identity\Application\DTOs\RoleFilterDTO;
use App\Modules\Identity\Application\DTOs\RoleStatsDTO;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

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
                $filter->isTemplate !== null,
                fn (Builder $query) => $query->where('is_template', $filter->isTemplate)
            )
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
            ->orderByDesc('is_template')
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
     * @param  list<string>|null  $addPermissions
     * @param  list<string>|null  $removePermissions
     */
    public function update(
        Role $role,
        array $data,
        ?array $permissions = null,
        ?array $addPermissions = null,
        ?array $removePermissions = null,
    ): Role {
        return DB::transaction(function () use ($role, $data, $permissions, $addPermissions, $removePermissions): Role {
            if ($data !== []) {
                $role->update($data);
            }

            if ($permissions !== null) {
                $role->syncPermissions($permissions);
            }

            if ($addPermissions !== null && $addPermissions !== []) {
                $role->givePermissionTo($addPermissions);
            }

            if ($removePermissions !== null && $removePermissions !== []) {
                foreach ($removePermissions as $permissionName) {
                    $role->revokePermissionTo($permissionName);
                }
            }

            return $role->refresh()->load('permissions')->loadCount(['permissions', 'users']);
        });
    }

    public function countUsers(Role $role): int
    {
        return $this->modelHasRolesQuery([$role->id])->count();
    }

    public function delete(Role $role): void
    {
        $role->delete();
    }

    public function deleteWithUsers(Role $role): int
    {
        return DB::transaction(function () use ($role): int {
            $detachedCount = $this->modelHasRolesQuery([$role->id])->delete();

            $role->delete();

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $detachedCount;
        });
    }

    /**
     * @param  list<int>  $roleIds
     */
    public function syncUserRoles(User $user, array $roleIds): User
    {
        /** @var User $updated */
        $updated = $this->syncUsersRoles(collect([$user]), $roleIds)->first();

        return $updated;
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  list<int>  $roleIds
     * @return Collection<int, User>
     */
    public function syncUsersRoles(Collection $users, array $roleIds): Collection
    {
        return DB::transaction(function () use ($users, $roleIds): Collection {
            $roles = $roleIds !== []
                ? Role::query()
                    ->where('guard_name', SystemPermission::GUARD)
                    ->whereIn('id', $roleIds)
                    ->get()
                : collect();

            $detachedCustomRoleIds = [];
            $updatedUsers = collect();

            foreach ($users as $user) {
                $previousCustomRoleIds = $user->roles()
                    ->where('guard_name', SystemPermission::GUARD)
                    ->where('is_template', false)
                    ->pluck('roles.id')
                    ->all();

                $user->syncRoles($roles);
                $user->syncPermissions([]);

                $detached = array_diff($previousCustomRoleIds, $roleIds);

                if ($detached !== []) {
                    array_push($detachedCustomRoleIds, ...$detached);
                }

                $updatedUsers->push(
                    $user->refresh()->load(['departments', 'roles.permissions', 'permissions'])
                );
            }

            $uniqueDetachedIds = array_values(array_unique(array_map('intval', $detachedCustomRoleIds)));

            if ($uniqueDetachedIds !== []) {
                $this->deleteOrphanCustomRoles($uniqueDetachedIds);
            }

            return $updatedUsers;
        });
    }

    /**
     * @param  list<string>  $permissions
     */
    public function assignCustomPermissions(User $user, string $roleName, array $permissions): User
    {
        return DB::transaction(function () use ($user, $roleName, $permissions): User {
            /** @var Role|null $existingCustomRole */
            $existingCustomRole = $user->roles()
                ->where('guard_name', SystemPermission::GUARD)
                ->where('is_template', false)
                ->first();

            $uniqueName = $this->resolveUniqueCustomRoleName($roleName, $user->id, $existingCustomRole?->id);

            if ($existingCustomRole !== null) {
                $existingCustomRole->update([
                    'name' => $uniqueName,
                    'label' => $roleName,
                ]);
                $customRole = $existingCustomRole;
            } else {
                /** @var Role $customRole */
                $customRole = Role::query()->create([
                    'name' => $uniqueName,
                    'label' => $roleName,
                    'description' => "دور مخصص للمستخدم ({$user->name}).",
                    'is_system' => false,
                    'is_template' => false,
                    'guard_name' => SystemPermission::GUARD,
                ]);
            }

            $customRole->syncPermissions($permissions);
            $user->syncRoles([$customRole]);
            $user->syncPermissions([]);

            return $user->refresh()->load(['departments', 'roles.permissions', 'permissions']);
        });
    }

    public function getStats(): RoleStatsDTO
    {
        $roles = Role::query()
            ->where('guard_name', SystemPermission::GUARD)
            ->withCount(['users', 'permissions'])
            ->orderByDesc('users_count')
            ->orderBy('name')
            ->get();

        $allRoles = $roles
            ->map(static fn (Role $role): array => [
                'id' => (int) $role->id,
                'name' => $role->name,
                'label' => (string) ($role->label ?? $role->name),
                'is_template' => (bool) $role->is_template,
                'users_count' => (int) ($role->users_count ?? 0),
            ])
            ->values()
            ->all();

        $mapDetailedRole = static fn (Role $role): array => [
            'id' => (int) $role->id,
            'name' => $role->name,
            'label' => (string) ($role->label ?? $role->name),
            'is_system' => (bool) ($role->is_system ?? false),
            'users_count' => (int) ($role->users_count ?? 0),
            'permissions_count' => (int) ($role->permissions_count ?? 0),
        ];

        $templates = $roles
            ->filter(static fn (Role $role): bool => (bool) $role->is_template)
            ->map($mapDetailedRole)
            ->values()
            ->all();

        $customRoles = $roles
            ->filter(static fn (Role $role): bool => ! (bool) $role->is_template)
            ->map($mapDetailedRole)
            ->values()
            ->all();

        return new RoleStatsDTO(
            rolesCount: count($allRoles),
            templatesCount: count($templates),
            customRolesCount: count($customRoles),
            roles: $allRoles,
            templates: $templates,
            customRoles: $customRoles,
        );
    }

    private function resolveUniqueCustomRoleName(string $roleName, int $userId, ?int $ignoreRoleId = null): string
    {
        $exists = static fn (string $candidate): bool => Role::query()
            ->where('guard_name', SystemPermission::GUARD)
            ->where('name', $candidate)
            ->when($ignoreRoleId !== null, fn (Builder $query) => $query->where('id', '!=', $ignoreRoleId))
            ->exists();

        if (! $exists($roleName)) {
            return $roleName;
        }

        $candidate = "{$roleName} (#{$userId})";
        $suffix = 2;

        while ($exists($candidate)) {
            $candidate = "{$roleName} (#{$userId}-{$suffix})";
            $suffix++;
        }

        return $candidate;
    }

    /**
     * @param  list<int>  $roleIds
     */
    private function deleteOrphanCustomRoles(array $roleIds): void
    {
        if ($roleIds === []) {
            return;
        }

        $pivotRole = (string) (config('permission.column_names.role_pivot_key') ?: 'role_id');
        $assignedIds = $this->modelHasRolesQuery($roleIds)
            ->distinct()
            ->pluck($pivotRole)
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $orphanIds = array_values(array_diff($roleIds, $assignedIds));

        if ($orphanIds !== []) {
            Role::query()
                ->whereIn('id', $orphanIds)
                ->where('is_template', false)
                ->where('is_system', false)
                ->delete();
        }
    }

    /**
     * @param  list<int>  $roleIds
     */
    private function modelHasRolesQuery(array $roleIds): QueryBuilder
    {
        $table = (string) config('permission.table_names.model_has_roles', 'model_has_roles');
        $pivotRole = (string) (config('permission.column_names.role_pivot_key') ?: 'role_id');

        return DB::table($table)->whereIn($pivotRole, $roleIds);
    }
}
