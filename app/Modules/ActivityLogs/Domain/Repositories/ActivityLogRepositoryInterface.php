<?php

namespace App\Modules\ActivityLogs\Domain\Repositories;

use App\Modules\ActivityLogs\Application\DTOs\ActivityLogFilterDTO;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogStatsDTO;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogWeekDTO;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsFilterDTO;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsItemDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\Activitylog\Models\Activity;

interface ActivityLogRepositoryInterface
{
    public function paginate(ActivityLogFilterDTO $filter): LengthAwarePaginator;

    public function paginateByWeek(ActivityLogWeekDTO $week, ActivityLogFilterDTO $filter): LengthAwarePaginator;

    public function findById(int $id): ?Activity;

    public function getForSubject(string $logName, int $subjectId, int $perPage = 15): LengthAwarePaginator;

    public function getStats(?string $logName = null): ActivityLogStatsDTO;

    public function getWeeklyStats(WeeklyActivityStatsFilterDTO $filter): WeeklyActivityStatsItemDTO;
}
