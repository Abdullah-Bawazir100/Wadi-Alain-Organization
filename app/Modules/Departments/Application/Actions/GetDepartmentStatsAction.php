<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Application\DTOs\DepartmentStatsDTO;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class GetDepartmentStatsAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
    ) {}

    public function execute(): DepartmentStatsDTO
    {
        return $this->departmentRepository->getStats();
    }
}
