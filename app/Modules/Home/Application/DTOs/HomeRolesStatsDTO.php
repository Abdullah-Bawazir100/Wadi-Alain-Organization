<?php

namespace App\Modules\Home\Application\DTOs;

/**
 * Immutable system roles and permissions overview statistics payload for Home.
 */
final readonly class HomeRolesStatsDTO
{
    /**
     * @param  list<HomeRoleStatsDTO>  $roles
     */
    public function __construct(
        public int $rolesCount = 0,
        public int $templatesCount = 0,
        public int $customRolesCount = 0,
        public int $permissionsCount = 0,
        public array $roles = [],
    ) {}

    /**
     * @return array{
     *     roles_count: int,
     *     templates_count: int,
     *     custom_roles_count: int,
     *     permissions_count: int,
     *     roles: list<array{
     *         id: int,
     *         name: string,
     *         label: string,
     *         is_template: bool,
     *         users_count: int,
     *         permissions_count: int
     *     }>
     * }
     */
    public function toArray(): array
    {
        return [
            'roles_count' => $this->rolesCount,
            'templates_count' => $this->templatesCount,
            'custom_roles_count' => $this->customRolesCount,
            'permissions_count' => $this->permissionsCount,
            'roles' => array_map(
                static fn (HomeRoleStatsDTO $role): array => $role->toArray(),
                $this->roles,
            ),
        ];
    }
}
