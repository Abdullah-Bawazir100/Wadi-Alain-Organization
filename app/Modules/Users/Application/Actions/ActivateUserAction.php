<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Exceptions\CannotModifySuperAdminException;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;
use App\Modules\Users\Domain\Exceptions\CannotChangeOwnStatusException;
use App\Modules\Users\Domain\Exceptions\UserAlreadyActiveException;
use App\Modules\Users\Domain\Exceptions\UserDepartmentInactiveException;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;

class ActivateUserAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    /**
     * @throws UserNotFoundException
     * @throws CannotChangeOwnStatusException
     * @throws CannotModifySuperAdminException
     * @throws UserAlreadyActiveException
     * @throws UserDepartmentInactiveException
     */
    public function execute(int $id, ?int $actorId = null, ?User $actor = null): User
    {
        $effectiveActorId = $actor?->id ?? $actorId;
        $user = $this->userRepository->findById($id);

        if (! $user) {
            throw new UserNotFoundException;
        }

        if ($effectiveActorId !== null && $user->id === $effectiveActorId) {
            throw new CannotChangeOwnStatusException;
        }

        $this->superAdminGuard->assertCanModifyUser($actor, $user);

        if ($user->is_active) {
            throw new UserAlreadyActiveException;
        }

        $departments = $user->departments;

        if ($departments->isNotEmpty() && $departments->every(fn ($department): bool => ! $department->is_active)) {
            $firstInactive = $departments->first();

            throw new UserDepartmentInactiveException(
                departmentId: $firstInactive->id,
                departmentName: $firstInactive->name,
            );
        }

        $activated = $user->withoutActivityLogging(
            fn () => $this->userRepository->activate($user)
        );

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'users',
            event: ActivityEvent::ACTIVATED->value,
            description: "تم تفعيل المستخدم ({$activated->name}).",
            subject: $activated,
            changes: [
                'old' => ['is_active' => false],
                'attributes' => ['is_active' => true],
            ],
        ));

        return $activated;
    }
}
