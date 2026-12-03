<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\UpdateRoleDTO;
use App\Modules\Identity\Domain\Enums\SystemRole;
use App\Modules\Identity\Domain\Exceptions\ProtectedRoleException;
use App\Modules\Identity\Domain\Exceptions\RoleNotFoundException;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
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
    ) {}

    /**
     * @throws RoleNotFoundException
     * @throws ProtectedRoleException
     */
    public function execute(int $id, UpdateRoleDTO $dto): Role
    {
        $role = $this->roleRepository->findById($id);

        if (! $role) {
            throw new RoleNotFoundException;
        }

        if ($role->is_system || $role->name === SystemRole::SUPER_ADMIN->value) {
            throw new ProtectedRoleException;
        }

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
