<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\Department;
use App\Modules\Departments\Domain\Exceptions\DepartmentAlreadyDeactivatedException;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;

class DeactivateDepartmentAction
{
    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    /**
     * @throws DepartmentNotFoundException
     * @throws DepartmentAlreadyDeactivatedException
     */
    public function execute(int $id): Department
    {
        $department = $this->departmentRepository->findById($id);

        if (! $department) {
            throw new DepartmentNotFoundException;
        }

        if (! $department->is_active) {
            throw new DepartmentAlreadyDeactivatedException;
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

        return $deactivated;
    }
}
