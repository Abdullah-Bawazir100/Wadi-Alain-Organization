<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Application\DTOs\UpdateRoleDTO;
use App\Modules\Identity\Domain\Enums\SystemRole;
use App\Modules\Identity\Domain\Exceptions\PermissionEscalationException;
use App\Modules\Identity\Domain\Exceptions\ProtectedRoleException;
use App\Modules\Identity\Domain\Exceptions\RoleNotFoundException;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Modules\Identity\Domain\Services\PermissionEscalationGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Spatie\Permission\Models\Role;

class UpdateRoleAction
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly PermissionEscalationGuard $permissionEscalationGuard = new PermissionEscalationGuard,
    ) {}

    /**
     * @throws RoleNotFoundException
     * @throws ProtectedRoleException
     * @throws PermissionEscalationException
     */
    public function execute(int $id, UpdateRoleDTO $dto, ?User $actor = null): Role
    {
        $role = $this->roleRepository->findById($id);

        if (! $role) {
            throw new RoleNotFoundException;
        }

        if ($role->is_system || $role->name === SystemRole::SUPER_ADMIN->value) {
            throw new ProtectedRoleException;
        }

        $this->permissionEscalationGuard->assertCanModifyRole($actor, $role);

        $requestedPermissions = array_values(array_unique([
            ...($dto->permissions ?? []),
            ...($dto->addPermissions ?? []),
        ]));
        $this->permissionEscalationGuard->assertCanGrantPermissions($actor, $requestedPermissions);

        if ($dto->isEmpty()) {
            return $role;
        }

        $updated = $this->roleRepository->update(
            $role,
            $dto->toArray(),
            $dto->permissions,
            $dto->addPermissions,
            $dto->removePermissions,
        );
        $this->cacheInvalidator->clear();
        $displayName = $updated->label ?: $updated->name;

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'roles',
            event: ActivityEvent::UPDATED->value,
            description: "تم تحديث الدور ({$displayName}).",
            subject: $updated,
            properties: array_filter([
                'permissions' => $dto->permissions,
                'add_permissions' => $dto->addPermissions,
                'remove_permissions' => $dto->removePermissions,
            ], static fn (mixed $v): bool => $v !== null),
        ));

        return $updated;
    }
}
