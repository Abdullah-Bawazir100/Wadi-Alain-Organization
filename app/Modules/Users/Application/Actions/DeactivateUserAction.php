<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\User;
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
    ) {}

    /**
     * @throws UserNotFoundException
     * @throws CannotDeactivateSelfException
     * @throws UserAlreadyDeactivatedException
     */
    public function execute(int $id, ?int $actorId = null): User
    {
        $user = $this->userRepository->findById($id);

        if (! $user) {
            throw new UserNotFoundException;
        }

        if ($actorId !== null && $user->id === $actorId) {
            throw new CannotDeactivateSelfException;
        }

        if (! $user->is_active) {
            throw new UserAlreadyDeactivatedException;
        }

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
