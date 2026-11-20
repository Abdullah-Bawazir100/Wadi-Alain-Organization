<?php

namespace App\Modules\ActivityLogs\Application\Actions;

use App\Modules\ActivityLogs\Domain\Repositories\ActivityLogRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetSubjectActivityLogsAction
{
    public function __construct(
        private readonly ActivityLogRepositoryInterface $activityLogRepository,
    ) {}

    public function execute(string $logName, int $subjectId, int $perPage = 15): LengthAwarePaginator
    {
        $perPage = max(1, min(100, $perPage));

        return $this->activityLogRepository->getForSubject($logName, $subjectId, $perPage);
    }
}
