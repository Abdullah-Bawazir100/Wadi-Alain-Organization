<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\User;
use App\Modules\Auth\Domain\Exceptions\DepartmentDeactivatedException;
use App\Modules\Auth\Domain\Services\UserDepartmentAccessGuard;
use App\Modules\Departments\Application\DTOs\ActivateDepartmentResultDTO;
use App\Modules\Departments\Domain\Exceptions\DepartmentAlreadyActiveException;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;

class ActivateDepartmentAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly UserDepartmentAccessGuard $userDepartmentAccessGuard = new UserDepartmentAccessGuard,
    ) {}

    /**
     * @throws DepartmentNotFoundException
     * @throws DepartmentDeactivatedException
     * @throws DepartmentAlreadyActiveException
     */
    public function execute(int $id, bool $activateUsers = false, ?User $actor = null): ActivateDepartmentResultDTO
    {
        $department = $this->departmentRepository->findById($id);

        if (! $department) {
            throw new DepartmentNotFoundException;
        }

        $this->userDepartmentAccessGuard->assertCanAccessDepartment($actor, (int) $department->id);

        if ($department->is_active) {
            throw new DepartmentAlreadyActiveException;
        }

        if ($activateUsers) {
            $inactiveUsersCount = $this->departmentRepository->countInactiveUsers($department);

            if ($inactiveUsersCount > 0) {
                $result = $department->withoutActivityLogging(
                    fn () => $this->departmentRepository->activateWithUsers($department)
                );

                $activated = $result['department'];
                $activatedUsersCount = $result['activated_users_count'];

                $this->activityLogger->record(new RecordActivityDTO(
                    logName: 'departments',
                    event: ActivityEvent::ACTIVATED->value,
                    description: "تم تفعيل القسم ({$activated->name}) مع تفعيل {$activatedUsersCount} موظف تابع له.",
                    subject: $activated,
                    properties: [
                        'activated_users_count' => $activatedUsersCount,
                    ],
                    changes: [
                        'old' => ['is_active' => false],
                        'attributes' => ['is_active' => true],
                    ],
                ));

                return new ActivateDepartmentResultDTO(
                    department: $activated,
                    activatedUsersCount: $activatedUsersCount,
                );
            }
        }

        $activated = $department->withoutActivityLogging(
            fn () => $this->departmentRepository->activate($department)
        );

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'departments',
            event: ActivityEvent::ACTIVATED->value,
            description: "تم تفعيل القسم ({$activated->name}).",
            subject: $activated,
            changes: [
                'old' => ['is_active' => false],
                'attributes' => ['is_active' => true],
            ],
        ));

        return new ActivateDepartmentResultDTO(
            department: $activated,
            activatedUsersCount: 0,
        );
    }
}
