<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetDepartmentsWithUsersAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
    ) {}

    public function execute(int $perPage = 15): LengthAwarePaginator
    {
        $clampedPerPage = max(1, min(100, $perPage));

        return $this->departmentRepository->getAllWithUsers($clampedPerPage);
    }
}
