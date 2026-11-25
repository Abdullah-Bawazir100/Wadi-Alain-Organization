<?php

namespace App\Modules\Departments\Application\Actions;

use App\Models\Department;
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
    ) {}

    /**
     * @throws DepartmentNotFoundException
     * @throws DepartmentAlreadyActiveException
     */
    public function execute(int $id): Department
    {
        $department = $this->departmentRepository->findById($id);

        if (! $department) {
            throw new DepartmentNotFoundException;
        }

        if ($department->is_active) {
            throw new DepartmentAlreadyActiveException;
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

        return $activated;
    }
}
