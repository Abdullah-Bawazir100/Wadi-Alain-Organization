<?php

namespace App\Modules\ActivityLogs\Application\Actions;

use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsFilterDTO;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsItemDTO;
use App\Modules\ActivityLogs\Domain\Repositories\ActivityLogRepositoryInterface;

class GetWeeklyActivityLogStatsAction
{
    public function __construct(
        private readonly ActivityLogRepositoryInterface $activityLogRepository,
    ) {}

    public function execute(WeeklyActivityStatsFilterDTO $filter): WeeklyActivityStatsItemDTO
    {
        return $this->activityLogRepository->getWeeklyStats($filter);
    }
}
