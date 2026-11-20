<?php

namespace App\Modules\ActivityLogs\Application\Actions;

use App\Modules\ActivityLogs\Application\DTOs\ActivityLogStatsDTO;
use App\Modules\ActivityLogs\Domain\Repositories\ActivityLogRepositoryInterface;

class GetActivityLogStatsAction
{
    public function __construct(
        private readonly ActivityLogRepositoryInterface $activityLogRepository,
    ) {}

    public function execute(?string $logName = null): ActivityLogStatsDTO
    {
        return $this->activityLogRepository->getStats($logName);
    }
}
