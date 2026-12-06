<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\Department;
use App\Models\User;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Modules\Identity\Domain\Exceptions\CannotModifySuperAdminException;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;
use App\Modules\Users\Application\DTOs\UpdateUserDepartmentStatusDTO;
use App\Modules\Users\Domain\Exceptions\CannotChangeOwnStatusException;
use App\Modules\Users\Domain\Exceptions\UserAlreadyActiveException;
use App\Modules\Users\Domain\Exceptions\UserAlreadyDeactivatedException;
use App\Modules\Users\Domain\Exceptions\UserDepartmentInactiveException;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Exceptions\UserNotInDepartmentException;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;

class UpdateUserDepartmentStatusAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    /**
     * @throws UserNotFoundException
     * @throws DepartmentNotFoundException
     * @throws CannotChangeOwnStatusException
     * @throws CannotModifySuperAdminException
     * @throws UserNotInDepartmentException
     * @throws UserDepartmentInactiveException
     * @throws UserAlreadyActiveException
     * @throws UserAlreadyDeactivatedException
     */
    public function execute(
        UpdateUserDepartmentStatusDTO $dto,
        ?int $actorId = null,
        ?User $actor = null,
    ): User {
        $effectiveActorId = $actor?->id ?? $actorId;

        $user = $this->userRepository->findById($dto->userId);

        if (! $user) {
            throw new UserNotFoundException;
        }

        if ($effectiveActorId !== null && $user->id === $effectiveActorId) {
            throw new CannotChangeOwnStatusException;
        }

        $this->superAdminGuard->assertCanModifyUser($actor, $user);

        $department = $this->departmentRepository->findById($dto->departmentId);

        if (! $department) {
            throw new DepartmentNotFoundException;
        }

        /** @var Department|null $linkedDepartment */
        $linkedDepartment = $user->departments->firstWhere('id', $department->id);

        if (! $linkedDepartment) {
            throw new UserNotInDepartmentException;
        }

        $currentPivotActive = (bool) ($linkedDepartment->pivot?->is_active ?? true);

        if ($dto->active) {
            if (! $department->is_active) {
                throw new UserDepartmentInactiveException(
                    departmentId: (int) $department->id,
                    departmentName: (string) $department->name,
                );
            }

            if ($currentPivotActive) {
                throw new UserAlreadyActiveException('المستخدم نشط بالفعل داخل هذا القسم.');
            }
        } elseif (! $currentPivotActive) {
            throw new UserAlreadyDeactivatedException('المستخدم موقف بالفعل داخل هذا القسم.');
        }

        $updatedUser = $this->userRepository->updateDepartmentStatus($user, (int) $department->id, $dto->active);

        $event = $dto->active ? ActivityEvent::ACTIVATED->value : ActivityEvent::DEACTIVATED->value;
        $description = $dto->active
            ? "تم تفعيل المستخدم ({$updatedUser->name}) داخل القسم ({$department->name})."
            : "تم إيقاف المستخدم ({$updatedUser->name}) داخل القسم ({$department->name}).";

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'users',
            event: $event,
            description: $description,
            subject: $updatedUser,
            properties: [
                'department_id' => $department->id,
                'department_name' => $department->name,
            ],
            changes: [
                'old' => ['department_is_active' => $currentPivotActive],
                'attributes' => ['department_is_active' => $dto->active],
            ],
        ));

        return $updatedUser;
    }
}
