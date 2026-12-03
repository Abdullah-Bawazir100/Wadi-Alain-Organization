<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Exceptions\CannotModifySuperAdminException;
use App\Modules\Identity\Domain\Exceptions\LastSuperAdminException;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;
use App\Modules\Users\Domain\Exceptions\CannotDeactivateSelfException;
use App\Modules\Users\Domain\Exceptions\UserAlreadyDeactivatedException;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;

class DeactivateUserAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    /**
     * @throws UserNotFoundException
     * @throws CannotDeactivateSelfException
     * @throws UserAlreadyDeactivatedException
     * @throws CannotModifySuperAdminException
     * @throws LastSuperAdminException
     */
    public function execute(int $id, ?int $actorId = null, ?User $actor = null): User
    {
        $effectiveActorId = $actor?->id ?? $actorId;
        $user = $this->userRepository->findById($id);

        if (! $user) {
            throw new UserNotFoundException;
        }

        if ($effectiveActorId !== null && $user->id === $effectiveActorId) {
            throw new CannotDeactivateSelfException;
        }

        $this->superAdminGuard->assertCanModifyUser($actor, $user);

        if (! $user->is_active) {
            throw new UserAlreadyDeactivatedException;
        }

        $this->superAdminGuard->assertNotRemovingLastActiveSuperAdmin($user, deactivating: true);

        $deactivated = $user->withoutActivityLogging(
            fn () => $this->userRepository->deactivate($user)
        );

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'users',
            event: ActivityEvent::DEACTIVATED->value,
            description: "تم إيقاف المستخدم ({$deactivated->name}).",
            subject: $deactivated,
            changes: [
                'old' => ['is_active' => true],
                'attributes' => ['is_active' => false],
            ],
        ));

        return $deactivated;
    }
}
