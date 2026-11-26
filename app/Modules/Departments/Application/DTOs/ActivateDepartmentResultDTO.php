<?php

namespace App\Modules\Departments\Application\DTOs;

use App\Models\Department;

final readonly class ActivateDepartmentResultDTO
{
    public function __construct(
        public Department $department,
        public int $activatedUsersCount = 0,
    ) {}
}
