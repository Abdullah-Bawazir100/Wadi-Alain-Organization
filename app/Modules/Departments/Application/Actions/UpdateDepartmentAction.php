<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\Department;
use App\Models\User;
use App\Modules\Auth\Domain\Exceptions\DepartmentDeactivatedException;
use App\Modules\Auth\Domain\Services\UserDepartmentAccessGuard;
use App\Modules\Departments\Application\DTOs\UpdateDepartmentDTO;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Shared\Archive\Contracts\DepartmentArchiveProvisionerInterface;
use Illuminate\Support\Facades\DB;

class UpdateDepartmentAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly UserDepartmentAccessGuard $userDepartmentAccessGuard = new UserDepartmentAccessGuard,
        private readonly ?DepartmentArchiveProvisionerInterface $archiveProvisioner = null,
    ) {}

    /**
     * @throws DepartmentNotFoundException
     * @throws DepartmentDeactivatedException
     */
    public function execute(int $id, UpdateDepartmentDTO $dto, ?User $actor = null): Department
    {
        $department = $this->departmentRepository->findById($id);

        if (! $department) {
            throw new DepartmentNotFoundException;
        }

        $this->userDepartmentAccessGuard->assertCanAccessDepartment($actor, (int) $department->id);

        $oldName = trim((string) $department->name);

        $callback = function () use ($department, $dto, $oldName, $actor): Department {
            $updated = $this->departmentRepository->update($department, $dto->toArray());
            $newName = trim((string) $updated->name);

            if ($this->archiveProvisioner !== null && $newName !== $oldName) {
                $this->archiveProvisioner->syncDepartmentName($updated, $oldName, $actor);
            }

            return $updated;
        };

        if ($this->archiveProvisioner !== null && function_exists('app') && app()->bound('db')) {
            return DB::transaction($callback);
        }

        return $callback();
    }
}
