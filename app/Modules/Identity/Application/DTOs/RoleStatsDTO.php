<?php

namespace App\Modules\Identity\Application\DTOs;

final readonly class RoleStatsDTO
{
    /**
     * @param  list<array{
     *     id: int,
     *     name: string,
     *     label: string,
     *     is_template: bool,
     *     users_count: int
     * }>  $roles
     * @param  list<array{
     *     id: int,
     *     name: string,
     *     label: string,
     *     is_system: bool,
     *     users_count: int,
     *     permissions_count: int
     * }>  $templates
     * @param  list<array{
     *     id: int,
     *     name: string,
     *     label: string,
     *     is_system: bool,
     *     users_count: int,
     *     permissions_count: int
     * }>  $customRoles
     */
    public function __construct(
        public int $rolesCount,
        public int $templatesCount,
        public int $customRolesCount,
        public array $roles,
        public array $templates,
        public array $customRoles,
    ) {}

    /**
     * @return array{
     *     roles_count: int,
     *     templates_count: int,
     *     custom_roles_count: int,
     *     roles: list<array{
     *         id: int,
     *         name: string,
     *         label: string,
     *         is_template: bool,
     *         users_count: int
     *     }>,
     *     templates: list<array{
     *         id: int,
     *         name: string,
     *         label: string,
     *         is_system: bool,
     *         users_count: int,
     *         permissions_count: int
     *     }>,
     *     custom_roles: list<array{
     *         id: int,
     *         name: string,
     *         label: string,
     *         is_system: bool,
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
            'roles' => $this->roles,
            'templates' => $this->templates,
            'custom_roles' => $this->customRoles,
        ];
    }
}
