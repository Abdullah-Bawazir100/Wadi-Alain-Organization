<?php

namespace App\Modules\ActivityLogs\Application\Actions;

use App\Modules\ActivityLogs\Domain\Exceptions\ActivityLogNotFoundException;
use App\Modules\ActivityLogs\Domain\Repositories\ActivityLogRepositoryInterface;
use Spatie\Activitylog\Models\Activity;

class FindActivityLogByIdAction
{
    public function __construct(
        private readonly ActivityLogRepositoryInterface $activityLogRepository,
    ) {}

    /**
     * @throws ActivityLogNotFoundException
     */
    public function execute(int $id): Activity
    {
        $activity = $this->activityLogRepository->findById($id);

        if (! $activity) {
            throw new ActivityLogNotFoundException;
        }

        return $activity;
    }
}
