<?php

namespace App\Modules\Identity\Domain\Repositories;

use App\Models\User;
use App\Modules\Identity\Application\DTOs\RoleFilterDTO;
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
     */
    public function update(Role $role, array $data, ?array $permissions = null): Role;

    public function countUsers(Role $role): int;

    public function delete(Role $role): void;

    /**
     * @param  list<int>  $roleIds
     */
    public function syncUserRoles(User $user, array $roleIds): User;

    /**
     * @param  list<string>  $permissions
     */
    public function assignCustomPermissions(User $user, string $roleName, array $permissions): User;
}
