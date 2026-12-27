<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Application\DTOs\CreateRoleDTO;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Modules\Identity\Domain\Services\PermissionEscalationGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Spatie\Permission\Models\Role;

class CreateRoleAction
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly PermissionEscalationGuard $permissionEscalationGuard = new PermissionEscalationGuard,
    ) {}

    public function execute(CreateRoleDTO $dto, ?User $actor = null): Role
    {
        $this->permissionEscalationGuard->assertCanGrantPermissions($actor, $dto->permissions);

        $role = $this->roleRepository->create($dto->toArray(), $dto->permissions);

        $displayName = $role->label ?: $role->name;

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'roles',
            event: ActivityEvent::CREATED->value,
            description: "تم إنشاء الدور ({$displayName}).",
            subject: $role,
            properties: [
                'permissions' => $dto->permissions,
            ],
        ));

        return $role;
    }
}
