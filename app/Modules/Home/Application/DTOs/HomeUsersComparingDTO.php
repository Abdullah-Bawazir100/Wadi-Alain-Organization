<?php

namespace App\Modules\Home\Application\DTOs;

/**
 * Immutable comparison payload of active versus inactive system users.
 */
final readonly class HomeUsersComparingDTO
{
    public function __construct(
        public int $activeUsers = 0,
        public int $inactiveUsers = 0,
    ) {}

    /**
     * @return array{
     *     active_users: int,
     *     inactive_users: int
     * }
     */
    public function toArray(): array
    {
        return [
            'active_users' => $this->activeUsers,
            'inactive_users' => $this->inactiveUsers,
        ];
    }
}
