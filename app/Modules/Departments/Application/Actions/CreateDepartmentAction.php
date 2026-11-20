<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\Department;
use App\Modules\Departments\Application\DTOs\CreateDepartmentDTO;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class CreateDepartmentAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
    ) {}

    public function execute(CreateDepartmentDTO $dto): Department
    {
        return $this->departmentRepository->create($dto->toArray());
    }
}
