<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Exceptions\CannotModifyOwnRolesException;
use App\Modules\Identity\Domain\Exceptions\CannotModifySuperAdminException;
use App\Modules\Identity\Domain\Exceptions\LastSuperAdminException;
use App\Modules\Identity\Domain\Exceptions\PermissionEscalationException;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Modules\Identity\Domain\Services\PermissionEscalationGuard;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;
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
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
        private readonly PermissionEscalationGuard $permissionEscalationGuard = new PermissionEscalationGuard,
    ) {}

    /**
     * @param  list<string>  $permissions
     *
     * @throws UserNotFoundException
     * @throws CannotModifyOwnRolesException
     * @throws CannotModifySuperAdminException
     * @throws LastSuperAdminException
     * @throws PermissionEscalationException
     */
    public function execute(int $userId, string $roleName, array $permissions, ?int $actorId = null, ?User $actor = null): User
    {
        $effectiveActorId = $actor?->id ?? $actorId;
        $user = $this->userRepository->findById($userId);

        if (! $user) {
            throw new UserNotFoundException;
        }

        if ($effectiveActorId !== null && $user->id === $effectiveActorId) {
            throw new CannotModifyOwnRolesException;
        }

        $this->superAdminGuard->assertCanModifyUser($actor, $user);
        $this->superAdminGuard->assertNotRemovingLastActiveSuperAdmin($user, nextRoleIds: []);

        $cleanRoleName = trim($roleName);
        /** @var list<string> $uniquePermissions */
        $uniquePermissions = array_values(array_unique($permissions));

        $this->permissionEscalationGuard->assertCanGrantPermissions($actor, $uniquePermissions);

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
