<?php

namespace App\Modules\ActivityLogs\Infrastructure\Repositories;

use App\Models\User;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogFilterDTO;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogStatsDTO;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogWeekDTO;
use App\Modules\ActivityLogs\Application\DTOs\DailyActivityStatsItemDTO;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsFilterDTO;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsItemDTO;
use App\Modules\ActivityLogs\Domain\Repositories\ActivityLogRepositoryInterface;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;

class ActivityLogRepositoryImplementation implements ActivityLogRepositoryInterface
{
    private const ARABIC_WEEK_DAYS = [
        0 => 'السبت',
        1 => 'الأحد',
        2 => 'الاثنين',
        3 => 'الثلاثاء',
        4 => 'الأربعاء',
        5 => 'الخميس',
        6 => 'الجمعة',
    ];

    private const CORE_EVENTS = [
        'created',
        'updated',
        'deleted',
        'activated',
        'deactivated',
    ];

    private const RESERVED_DAY_KEYS = [
        'day',
        'date',
        'total',
    ];

    public function paginate(ActivityLogFilterDTO $filter): LengthAwarePaginator
    {
        $query = $this->applyBaseFilter(Activity::query()->with(['causer', 'subject']), $filter);

        return $this->applyIndexSearch($query, $filter->search)
            ->when(
                $filter->period === ActivityLogFilterDTO::PERIOD_TODAY,
                fn (Builder $query) => $query->whereBetween('created_at', [
                    Carbon::today()->startOfDay(),
                    Carbon::today()->endOfDay(),
                ])
            )
            ->when(
                $filter->period === ActivityLogFilterDTO::PERIOD_WEEK,
                fn (Builder $query) => $query->where('created_at', '>=', Carbon::now()->subWeek())
            )
            ->when(
                $filter->period === ActivityLogFilterDTO::PERIOD_MONTH,
                fn (Builder $query) => $query->where('created_at', '>=', Carbon::now()->subMonth())
            )
            ->when(
                $filter->fromDate !== null,
                fn (Builder $query) => $query->where('created_at', '>=', Carbon::parse($filter->fromDate)->startOfDay())
            )
            ->when(
                $filter->toDate !== null,
                fn (Builder $query) => $query->where('created_at', '<=', Carbon::parse($filter->toDate)->endOfDay())
            )
            ->latest('id')
            ->paginate($filter->perPage);
    }

    public function paginateByWeek(ActivityLogWeekDTO $week, ActivityLogFilterDTO $filter): LengthAwarePaginator
    {
        return $this->applyFilter(Activity::query()->with(['causer', 'subject']), $filter)
            ->whereBetween('created_at', [$week->startDate, $week->endDate])
            ->latest('id')
            ->paginate($filter->perPage);
    }

    public function findById(int $id): ?Activity
    {
        return Activity::query()
            ->with(['causer', 'subject'])
            ->find($id);
    }

    public function getForSubject(string $logName, int $subjectId, int $perPage = 15): LengthAwarePaginator
    {
        return Activity::query()
            ->with(['causer', 'subject'])
            ->where('log_name', $logName)
            ->where('subject_id', $subjectId)
            ->latest('id')
            ->paginate($perPage);
    }

    public function getStats(?string $logName = null): ActivityLogStatsDTO
    {
        $baseQuery = Activity::query()
            ->when($logName !== null, fn (Builder $query) => $query->where('log_name', $logName));

        $total = (clone $baseQuery)->count();

        $todayCount = (clone $baseQuery)
            ->whereBetween('created_at', [
                Carbon::today()->startOfDay(),
                Carbon::today()->endOfDay(),
            ])
            ->count();

        /** @var array<string, int> $byModule */
        $byModule = (clone $baseQuery)
            ->selectRaw('log_name, COUNT(*) as count')
            ->whereNotNull('log_name')
            ->groupBy('log_name')
            ->pluck('count', 'log_name')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        /** @var array<string, int> $byEvent */
        $byEvent = (clone $baseQuery)
            ->selectRaw('event, COUNT(*) as count')
            ->whereNotNull('event')
            ->groupBy('event')
            ->pluck('count', 'event')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        return new ActivityLogStatsDTO(
            total: $total,
            todayCount: $todayCount,
            byModule: $byModule,
            byEvent: $byEvent,
        );
    }

    public function getWeeklyStats(WeeklyActivityStatsFilterDTO $filter): WeeklyActivityStatsItemDTO
    {
        $week = $filter->week;

        $rows = Activity::query()
            ->selectRaw('DATE(created_at) as log_date, event, COUNT(*) as count')
            ->when($filter->logName !== null, fn (Builder $query) => $query->where('log_name', $filter->logName))
            ->whereBetween('created_at', [$week->startDate, $week->endDate])
            ->groupByRaw('DATE(created_at), event')
            ->get();

        /**
         * @var array<string, array{
         *     day: string,
         *     date: string,
         *     created: int,
         *     updated: int,
         *     deleted: int,
         *     activated: int,
         *     deactivated: int,
         *     other_events: array<string, int>,
         *     total: int
         * }> $daysMap
         */
        $daysMap = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $dateString = $week->startDate->addDays($offset)->toDateString();
            $daysMap[$dateString] = [
                'day' => self::ARABIC_WEEK_DAYS[$offset],
                'date' => $dateString,
                'created' => 0,
                'updated' => 0,
                'deleted' => 0,
                'activated' => 0,
                'deactivated' => 0,
                'other_events' => [],
                'total' => 0,
            ];
        }

        $weekTotal = 0;

        foreach ($rows as $row) {
            $dateKey = (string) ($row->log_date ?? '');

            if (! isset($daysMap[$dateKey])) {
                continue;
            }

            $count = (int) $row->count;
            $event = (string) ($row->event ?? '');

            if (in_array($event, self::CORE_EVENTS, true)) {
                $daysMap[$dateKey][$event] += $count;
            } elseif ($event !== '' && ! in_array($event, self::RESERVED_DAY_KEYS, true)) {
                $daysMap[$dateKey]['other_events'][$event] = ($daysMap[$dateKey]['other_events'][$event] ?? 0) + $count;
            }

            $daysMap[$dateKey]['total'] += $count;
            $weekTotal += $count;
        }

        $days = array_values(array_map(
            static fn (array $day): DailyActivityStatsItemDTO => new DailyActivityStatsItemDTO(
                day: $day['day'],
                date: $day['date'],
                created: $day['created'],
                updated: $day['updated'],
                deleted: $day['deleted'],
                activated: $day['activated'],
                deactivated: $day['deactivated'],
                otherEvents: $day['other_events'],
                total: $day['total'],
            ),
            $daysMap
        ));

        return new WeeklyActivityStatsItemDTO(
            weekStart: $week->weekStartString(),
            weekEnd: $week->weekEndString(),
            days: $days,
            weekTotal: $weekTotal,
        );
    }

    /**
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    private function applyBaseFilter(Builder $query, ActivityLogFilterDTO $filter): Builder
    {
        return $query
            ->when(
                $filter->logName !== null,
                fn (Builder $q) => $q->where('log_name', $filter->logName)
            )
            ->when(
                $filter->event !== null,
                fn (Builder $q) => $q->where('event', $filter->event)
            )
            ->when(
                $filter->subjectId !== null,
                fn (Builder $q) => $q->where('subject_id', $filter->subjectId)
            )
            ->when(
                $filter->causerId !== null,
                fn (Builder $q) => $q->where('causer_id', $filter->causerId)
            );
    }

    /**
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    private function applyIndexSearch(Builder $query, ?string $search): Builder
    {
        return $query->when(
            $search !== null,
            function (Builder $q) use ($search): void {
                $like = '%'.$search.'%';

                $q->whereHasMorph(
                    'causer',
                    [User::class],
                    fn (Builder $causerQuery) => $causerQuery->where('name', 'like', $like)
                );
            }
        );
    }

    /**
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    private function applyFilter(Builder $query, ActivityLogFilterDTO $filter): Builder
    {
        return $this->applyBaseFilter($query, $filter)
            ->when(
                $filter->search !== null,
                function (Builder $q) use ($filter): void {
                    $searchTerm = $filter->search;
                    $like = '%'.$searchTerm.'%';
                    $matchedEvents = ActivityEvent::matchingValuesForSearch($searchTerm);

                    $q->where(function (Builder $subQuery) use ($like, $matchedEvents): void {
                        $subQuery->where('event', 'like', $like)
                            ->orWhereHasMorph(
                                'causer',
                                [User::class],
                                fn (Builder $causerQuery) => $causerQuery
                                    ->where('name', 'like', $like)
                            );

                        if ($matchedEvents !== []) {
                            $subQuery->orWhereIn('event', $matchedEvents);
                        }
                    });
                }
            );
    }
}
