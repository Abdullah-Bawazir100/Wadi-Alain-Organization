<?php

namespace App\Modules\Departments\Application\DTOs;

final readonly class DepartmentStatsDTO
{
    public function __construct(
        public int $total,
        public int $active,
        public int $inactive,
    ) {}

    /**
     * @return array{departments_count: int, active_departments_count: int, inactive_departments_count: int}
     */
    public function toArray(): array
    {
        return [
            'departments_count' => $this->total,
            'active_departments_count' => $this->active,
            'inactive_departments_count' => $this->inactive,
        ];
    }
}
