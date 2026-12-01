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

class AssignCustomUserPermissionsAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
    ) {}

    /**
     * @param  list<string>  $permissions
     *
     * @throws UserNotFoundException
     * @throws CannotModifyOwnRolesException
     */
    public function execute(int $userId, string $roleName, array $permissions, ?int $actorId = null): User
    {
        $user = $this->userRepository->findById($userId);

        if (! $user) {
            throw new UserNotFoundException;
        }

        if ($actorId !== null && $user->id === $actorId) {
            throw new CannotModifyOwnRolesException;
        }

        $cleanRoleName = trim($roleName);
        /** @var list<string> $uniquePermissions */
        $uniquePermissions = array_values(array_unique($permissions));

        $updatedUser = $this->roleRepository->assignCustomPermissions($user, $cleanRoleName, $uniquePermissions);
        $this->cacheInvalidator->clear();

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'users',
            event: ActivityEvent::UPDATED->value,
            description: "تم تخصيص صلاحيات المستخدم ({$updatedUser->name}) بالمسمى الوظيفي ({$cleanRoleName}).",
            subject: $updatedUser,
            properties: [
                'custom_role' => $cleanRoleName,
                'permissions' => $uniquePermissions,
            ],
        ));

        return $updatedUser;
    }
}
