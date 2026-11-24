<?php

namespace App\Modules\Departments\Application\DTOs;

use App\Models\Department;

final readonly class DeactivateDepartmentResultDTO
{
    public function __construct(
        public Department $department,
        public int $deactivatedUsersCount = 0,
    ) {}
}
