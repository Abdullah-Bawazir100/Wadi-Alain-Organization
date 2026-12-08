<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\Department;
use App\Models\User;
use App\Modules\Departments\Application\DTOs\CreateDepartmentDTO;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Shared\Archive\Contracts\DepartmentArchiveProvisionerInterface;
use Illuminate\Support\Facades\DB;

class CreateDepartmentAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly ?DepartmentArchiveProvisionerInterface $archiveProvisioner = null,
    ) {}

    public function execute(CreateDepartmentDTO $dto, ?User $actor = null): Department
    {
        $callback = function () use ($dto, $actor): Department {
            $department = $this->departmentRepository->create($dto->toArray());
            $this->archiveProvisioner?->provisionForDepartment($department, $actor);

            return $department;
        };

        if ($this->archiveProvisioner !== null && function_exists('app') && app()->bound('db')) {
            return DB::transaction($callback);
        }

        return $callback();
    }
}
