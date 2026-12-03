<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Exceptions\CannotModifyOwnRolesException;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Support\Collection;

class SyncUserRolesAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
    ) {}

    /**
     * @param  list<int>  $roleIds
     *
     * @throws UserNotFoundException
     * @throws CannotModifyOwnRolesException
     */
    public function execute(int $userId, array $roleIds, ?int $actorId = null): User
    {
        $user = $this->userRepository->findById($userId);

        if (! $user) {
            throw new UserNotFoundException;
        }

        if ($actorId !== null && $user->id === $actorId) {
            throw new CannotModifyOwnRolesException;
        }

        $updatedUser = $this->roleRepository->syncUserRoles($user, $roleIds);
        $this->cacheInvalidator->clear();

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'users',
            event: ActivityEvent::UPDATED->value,
            description: "تم تحديث أدوار المستخدم ({$updatedUser->name}).",
            subject: $updatedUser,
            properties: [
                'roles' => $updatedUser->roles->pluck('name')->values()->all(),
            ],
        ));

        return $updatedUser;
    }

    /**
     * @param  list<int>  $userIds
     * @param  list<int>  $roleIds
     * @return Collection<int, User>
     *
     * @throws UserNotFoundException
     * @throws CannotModifyOwnRolesException
     */
    public function executeMany(array $userIds, array $roleIds, ?int $actorId = null): Collection
    {
        $uniqueUserIds = array_values(array_unique(array_map('intval', $userIds)));

        if ($actorId !== null && in_array($actorId, $uniqueUserIds, true)) {
            throw new CannotModifyOwnRolesException;
        }

        /** @var Collection<int, User> $users */
        $users = collect();

        foreach ($uniqueUserIds as $userId) {
            $user = $this->userRepository->findById($userId);

            if (! $user) {
                throw new UserNotFoundException;
            }

            $users->push($user);
        }

        $updatedUsers = $this->roleRepository->syncUsersRoles($users, $roleIds);
        $this->cacheInvalidator->clear();

        foreach ($updatedUsers as $updatedUser) {
            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'users',
                event: ActivityEvent::UPDATED->value,
                description: "تم تحديث أدوار المستخدم ({$updatedUser->name}).",
                subject: $updatedUser,
                properties: [
                    'roles' => $updatedUser->roles->pluck('name')->values()->all(),
                ],
            ));
        }

        return $updatedUsers;
    }
}
