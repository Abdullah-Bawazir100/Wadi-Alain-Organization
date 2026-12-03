<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\Department;
use App\Models\User;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Modules\Identity\Domain\Exceptions\DepartmentScopeForbiddenException;
use App\Modules\Identity\Domain\Services\DepartmentScopeResolver;

class FindDepartmentByIdAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly DepartmentScopeResolver $departmentScopeResolver = new DepartmentScopeResolver,
    ) {}

    /**
     * @throws DepartmentNotFoundException
     * @throws DepartmentScopeForbiddenException
     */
    public function execute(int $id, ?User $actor = null): Department
    {
        $department = $this->departmentRepository->findById($id);

        if (! $department) {
            throw new DepartmentNotFoundException;
        }

        $scope = $this->departmentScopeResolver->resolveFor($actor);

        if ($scope->hasNoDepartments()) {
            throw DepartmentScopeForbiddenException::noDepartmentAssigned();
        }

        if (! $scope->allowsDepartment((int) $department->id)) {
            throw DepartmentScopeForbiddenException::outsideDepartmentScope('بيانات هذا القسم');
        }

        return $department;
    }
}
