<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Exceptions\DepartmentScopeForbiddenException;
use App\Modules\Identity\Domain\Services\DepartmentScopeResolver;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;

class FindUserByIdAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly DepartmentScopeResolver $departmentScopeResolver = new DepartmentScopeResolver,
    ) {}

    /**
     * @throws UserNotFoundException
     * @throws DepartmentScopeForbiddenException
     */
    public function execute(int $id, ?User $actor = null): User
    {
        $user = $this->userRepository->findById($id);

        if (! $user) {
            throw new UserNotFoundException;
        }

        $scope = $this->departmentScopeResolver->resolveFor($actor);

        if ($scope->hasNoDepartments()) {
            throw DepartmentScopeForbiddenException::noDepartmentAssigned();
        }

        if (! $scope->isUnrestricted()) {
            /** @var list<int> $targetDepartmentIds */
            $targetDepartmentIds = $user->relationLoaded('departments')
                ? $user->departments->pluck('id')->map(static fn (mixed $deptId): int => (int) $deptId)->values()->all()
                : $user->departments()->pluck('departments.id')->map(static fn (mixed $deptId): int => (int) $deptId)->values()->all();

            if (! $scope->allowsAnyDepartment($targetDepartmentIds)) {
                throw DepartmentScopeForbiddenException::outsideDepartmentScope('بيانات هذا المستخدم');
            }
        }

        return $user;
    }
}
