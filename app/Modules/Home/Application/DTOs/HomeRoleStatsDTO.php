<?php

namespace App\Modules\Home\Application\DTOs;

/**
 * Immutable per-role summary entry inside the Home roles_stats payload.
 */
final readonly class HomeRoleStatsDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public string $label,
        public bool $isTemplate = true,
        public int $usersCount = 0,
        public int $permissionsCount = 0,
    ) {}

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     label: string,
     *     is_template: bool,
     *     users_count: int,
     *     permissions_count: int
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'label' => $this->label,
            'is_template' => $this->isTemplate,
            'users_count' => $this->usersCount,
            'permissions_count' => $this->permissionsCount,
        ];
    }
}
