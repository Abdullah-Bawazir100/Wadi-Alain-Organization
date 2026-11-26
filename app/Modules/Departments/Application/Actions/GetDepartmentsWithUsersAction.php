<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use Illuminate\Support\Collection;

class GetDepartmentsWithUsersAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
    ) {}

    public function execute(): Collection
    {
        return $this->departmentRepository->getAllWithUsers();
    }
}
