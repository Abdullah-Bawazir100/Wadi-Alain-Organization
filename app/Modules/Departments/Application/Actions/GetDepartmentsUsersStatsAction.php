<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use Illuminate\Support\Collection;

class GetDepartmentsUsersStatsAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
    ) {}

    /**
     * @param  list<int>|null  $allowedDepartmentIds
     */
    public function execute(?array $allowedDepartmentIds = null): Collection
    {
        return $this->departmentRepository->getUsersStats($allowedDepartmentIds);
    }
}
