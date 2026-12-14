<?php

namespace App\Modules\Home\Application\DTOs;

/**
 * Immutable per-department summary payload for the Home overview stats.
 */
final readonly class HomeDepartmentStatsDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $isActive,
        public int $usersCount = 0,
        public int $filesCount = 0,
    ) {}

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     is_active: bool,
     *     users_count: int,
     *     files_count: int
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_active' => $this->isActive,
            'users_count' => $this->usersCount,
            'files_count' => $this->filesCount,
        ];
    }
}
