<?php

namespace App\Modules\Users\Application\DTOs;

final readonly class UserStatsDTO
{
    public function __construct(
        public int $total,
        public int $active,
        public int $inactive,
        public int $superAdmins = 0,
    ) {}

    /**
     * @return array{
     *     users_count: int,
     *     active_users_count: int,
     *     inactive_users_count: int,
     *     super_admins_count: int
     * }
     */
    public function toArray(): array
    {
        return [
            'users_count' => $this->total,
            'active_users_count' => $this->active,
            'inactive_users_count' => $this->inactive,
            'super_admins_count' => $this->superAdmins,
        ];
    }
}
