<?php

namespace App\Modules\ActivityLogs\Application\Actions;

use App\Modules\ActivityLogs\Application\DTOs\ActivityLogFilterDTO;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogWeekDTO;
use App\Modules\ActivityLogs\Domain\Exceptions\InvalidActivityLogWeekException;
use App\Modules\ActivityLogs\Domain\Repositories\ActivityLogRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetWeeklyActivityLogsAction
{
    public function __construct(
        private readonly ActivityLogRepositoryInterface $activityLogRepository,
    ) {}

    /**
     * @return array{week: ActivityLogWeekDTO, logs: LengthAwarePaginator}
     *
     * @throws InvalidActivityLogWeekException
     */
    public function execute(string $week, ActivityLogFilterDTO $filter): array
    {
        $weekDto = ActivityLogWeekDTO::fromString($week);
        $logs = $this->activityLogRepository->paginateByWeek($weekDto, $filter);

        return [
            'week' => $weekDto,
            'logs' => $logs,
        ];
    }
}
