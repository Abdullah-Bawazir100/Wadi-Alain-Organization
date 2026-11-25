<?php

namespace App\Modules\ActivityLogs\Application\Actions;

use App\Modules\ActivityLogs\Application\DTOs\ActivityLogFilterDTO;
use App\Modules\ActivityLogs\Domain\Repositories\ActivityLogRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetActivityLogsAction
{
    public function __construct(
        private readonly ActivityLogRepositoryInterface $activityLogRepository,
    ) {}

    public function execute(ActivityLogFilterDTO $filter): LengthAwarePaginator
    {
        return $this->activityLogRepository->paginate($filter);
    }
}
