<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\User;
use App\Modules\Departments\Application\DTOs\DeactivateDepartmentResultDTO;
use App\Modules\Departments\Domain\Exceptions\CannotDeactivateOwnDepartmentException;
use App\Modules\Departments\Domain\Exceptions\DepartmentAlreadyDeactivatedException;
use App\Modules\Departments\Domain\Exceptions\DepartmentHasActiveUsersException;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;

class DeactivateDepartmentAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    /**
     * @throws DepartmentNotFoundException
     * @throws DepartmentAlreadyDeactivatedException
     * @throws CannotDeactivateOwnDepartmentException
     * @throws DepartmentHasActiveUsersException
     */
    public function execute(
        int $id,
        bool $confirm = false,
        ?int $actorId = null,
        ?User $actor = null,
    ): DeactivateDepartmentResultDTO {
        $effectiveActorId = $actor?->id ?? $actorId;
        $department = $this->departmentRepository->findById($id);

        if (! $department) {
            throw new DepartmentNotFoundException;
        }

        if (! $department->is_active) {
            throw new DepartmentAlreadyDeactivatedException;
        }

        if (
            $effectiveActorId !== null
            && ! $this->superAdminGuard->isSuperAdmin($actor)
            && $this->departmentRepository->hasUser($department, $effectiveActorId)
        ) {
            throw new CannotDeactivateOwnDepartmentException;
        }

        $activeUsersCount = $this->departmentRepository->countActiveUsers($department);

        if ($activeUsersCount > 0) {
            if (! $confirm) {
                throw new DepartmentHasActiveUsersException($activeUsersCount);
            }

            $result = $department->withoutActivityLogging(
                fn () => $this->departmentRepository->deactivateWithUsers($department)
            );

            $deactivated = $result['department'];
            $deactivatedUsersCount = $result['deactivated_users_count'];

            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'departments',
                event: ActivityEvent::DEACTIVATED->value,
                description: "تم إيقاف القسم ({$deactivated->name}) مع إيقاف {$deactivatedUsersCount} موظف داخل هذا القسم.",
                subject: $deactivated,
                properties: [
                    'deactivated_users_count' => $deactivatedUsersCount,
                ],
                changes: [
                    'old' => ['is_active' => true],
                    'attributes' => ['is_active' => false],
                ],
            ));

            return new DeactivateDepartmentResultDTO(
                department: $deactivated,
                deactivatedUsersCount: $deactivatedUsersCount,
            );
        }

        $deactivated = $department->withoutActivityLogging(
            fn () => $this->departmentRepository->deactivate($department)
        );

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'departments',
            event: ActivityEvent::DEACTIVATED->value,
            description: "تم إيقاف القسم ({$deactivated->name}).",
            subject: $deactivated,
            changes: [
                'old' => ['is_active' => true],
                'attributes' => ['is_active' => false],
            ],
        ));

        return new DeactivateDepartmentResultDTO(
            department: $deactivated,
            deactivatedUsersCount: 0,
        );
    }
}
