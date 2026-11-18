<?php

namespace App\Modules\Departments\Application\Actions;

use App\Modules\Departments\Application\DTOs\CreateDepartmentDTO;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;

class CreateDepartmentAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $department_repository
    )
    {}

    public function execute(CreateDepartmentDTO $dto)
    {
        return $this->department_repository->create(
            $dto->toArray()
        );
    }
}
