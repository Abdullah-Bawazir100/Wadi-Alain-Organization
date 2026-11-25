<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Application\DTOs\DepartmentFilterDTO;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetDepartmentsAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
    ) {}

    public function execute(DepartmentFilterDTO $filter): LengthAwarePaginator
    {
        return $this->departmentRepository->paginate($filter);
    }
}
