<?php

namespace App\Modules\Identity\Domain\Repositories;

use App\Models\User;
use App\Modules\Identity\Application\DTOs\RoleFilterDTO;
use App\Modules\Identity\Application\DTOs\RoleStatsDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

interface RoleRepositoryInterface
{
    /**
     * @return Collection<int, Permission>
     */
    public function allPermissions(): Collection;

    public function paginate(RoleFilterDTO $filter): LengthAwarePaginator;

    public function findById(int $id): ?Role;

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $permissions
     */
    public function create(array $data, array $permissions): Role;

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
    ): Role;

    public function countUsers(Role $role): int;

    public function delete(Role $role): void;

    public function deleteWithUsers(Role $role): int;

    /**
     * @param  list<int>  $roleIds
     */
    public function syncUserRoles(User $user, array $roleIds): User;

    /**
     * @param  Collection<int, User>  $users
     * @param  list<int>  $roleIds
     * @return Collection<int, User>
     */
    public function syncUsersRoles(Collection $users, array $roleIds): Collection;

    /**
     * @param  list<string>  $permissions
     */
    public function assignCustomPermissions(User $user, string $roleName, array $permissions): User;

    public function getStats(): RoleStatsDTO;
}
