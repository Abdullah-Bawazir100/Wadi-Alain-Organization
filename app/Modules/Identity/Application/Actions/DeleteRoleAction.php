<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Application\DTOs\DeleteRoleResultDTO;
use App\Modules\Identity\Domain\Enums\SystemRole;
use App\Modules\Identity\Domain\Exceptions\PermissionEscalationException;
use App\Modules\Identity\Domain\Exceptions\ProtectedRoleException;
use App\Modules\Identity\Domain\Exceptions\RoleHasAssignedUsersException;
use App\Modules\Identity\Domain\Exceptions\RoleNotFoundException;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Modules\Identity\Domain\Services\PermissionEscalationGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;

class DeleteRoleAction
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly PermissionEscalationGuard $permissionEscalationGuard = new PermissionEscalationGuard,
    ) {}

    /**
     * @throws RoleNotFoundException
     * @throws ProtectedRoleException
     * @throws PermissionEscalationException
     * @throws RoleHasAssignedUsersException
     */
    public function execute(int $id, bool $confirm = false, ?User $actor = null): DeleteRoleResultDTO
    {
        $role = $this->roleRepository->findById($id);

        if (! $role) {
            throw new RoleNotFoundException;
        }

        if ($role->is_system || $role->name === SystemRole::SUPER_ADMIN->value) {
            throw new ProtectedRoleException;
        }

        $this->permissionEscalationGuard->assertCanModifyRole($actor, $role);

        $usersCount = $this->roleRepository->countUsers($role);
        $displayName = $role->label ?: $role->name;

        if ($usersCount > 0) {
            if (! $confirm) {
                throw new RoleHasAssignedUsersException($usersCount);
            }

            $detachedUsersCount = $this->roleRepository->deleteWithUsers($role);

            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'roles',
                event: ActivityEvent::DELETED->value,
                description: "تم حذف الدور ({$displayName}) مع فك ارتباط {$detachedUsersCount} مستخدم.",
                properties: [
                    'role_id' => $role->id,
                    'role_name' => $role->name,
                    'detached_users_count' => $detachedUsersCount,
                ],
            ));

            return new DeleteRoleResultDTO(
                roleId: (int) $role->id,
                roleName: $role->name,
                detachedUsersCount: $detachedUsersCount,
            );
        }

        $this->roleRepository->delete($role);

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'roles',
            event: ActivityEvent::DELETED->value,
            description: "تم حذف الدور ({$displayName}).",
            properties: [
                'role_id' => $role->id,
                'role_name' => $role->name,
            ],
        ));

        return new DeleteRoleResultDTO(
            roleId: (int) $role->id,
            roleName: $role->name,
            detachedUsersCount: 0,
        );
    }
}
