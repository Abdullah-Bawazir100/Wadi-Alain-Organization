<?php

namespace Tests\Unit\ActivityLogs;

use App\Modules\ActivityLogs\Application\Actions\FindActivityLogByIdAction;
use App\Modules\ActivityLogs\Application\Actions\GetActivityLogStatsAction;
use App\Modules\ActivityLogs\Application\Actions\GetSubjectActivityLogsAction;
use App\Modules\ActivityLogs\Application\Actions\GetWeeklyActivityLogsAction;
use App\Modules\ActivityLogs\Application\Actions\GetWeeklyActivityLogStatsAction;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogFilterDTO;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogStatsDTO;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogWeekDTO;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsFilterDTO;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsItemDTO;
use App\Modules\ActivityLogs\Domain\Exceptions\ActivityLogNotFoundException;
use App\Modules\ActivityLogs\Domain\Exceptions\InvalidActivityLogWeekException;
use App\Modules\ActivityLogs\Domain\Repositories\ActivityLogRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;
use Spatie\Activitylog\Models\Activity;

class ActivityLogActionsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_find_activity_log_by_id_throws_404_when_missing(): void
    {
        $repository = Mockery::mock(ActivityLogRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(404)->andReturn(null);

        $action = new FindActivityLogByIdAction($repository);

        $this->expectException(ActivityLogNotFoundException::class);
        $this->expectExceptionCode(404);

        $action->execute(404);
    }

    public function test_find_activity_log_by_id_returns_activity(): void
    {
        $activity = new Activity(['description' => 'عملية']);

        $repository = Mockery::mock(ActivityLogRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(1)->andReturn($activity);

        $action = new FindActivityLogByIdAction($repository);

        $this->assertSame($activity, $action->execute(1));
    }

    public function test_get_subject_activity_logs_clamps_per_page(): void
    {
        $paginator = new LengthAwarePaginator([], 0, 100);

        $repository = Mockery::mock(ActivityLogRepositoryInterface::class);
        $repository->shouldReceive('getForSubject')
            ->once()
            ->with('departments', 5, 100)
            ->andReturn($paginator);

        $action = new GetSubjectActivityLogsAction($repository);

        $this->assertSame($paginator, $action->execute('departments', 5, 999));
    }

    public function test_get_weekly_activity_logs_throws_on_invalid_week_without_querying_repository(): void
    {
        $repository = Mockery::mock(ActivityLogRepositoryInterface::class);
        $repository->shouldNotReceive('paginateByWeek');

        $action = new GetWeeklyActivityLogsAction($repository);

        $this->expectException(InvalidActivityLogWeekException::class);

        $action->execute('not-a-week', ActivityLogFilterDTO::fromArray([]));
    }

    public function test_get_weekly_activity_logs_returns_week_and_paginator(): void
    {
        $filter = ActivityLogFilterDTO::fromArray(['module' => 'departments']);
        $paginator = new LengthAwarePaginator([], 0, 15);

        $repository = Mockery::mock(ActivityLogRepositoryInterface::class);
        $repository->shouldReceive('paginateByWeek')
            ->once()
            ->with(
                Mockery::on(fn (ActivityLogWeekDTO $week): bool => $week->weekStartString() === '2026-11-14'),
                $filter
            )
            ->andReturn($paginator);

        $action = new GetWeeklyActivityLogsAction($repository);
        $result = $action->execute('2026-11-18', $filter);

        $this->assertSame('2026-11-14', $result['week']->weekStartString());
        $this->assertSame('2026-11-20', $result['week']->weekEndString());
        $this->assertSame($paginator, $result['logs']);
    }

    public function test_stats_actions_delegate_to_repository(): void
    {
        $stats = new ActivityLogStatsDTO(total: 5, todayCount: 2, byModule: ['departments' => 5], byEvent: ['created' => 5]);
        $weeklyFilter = WeeklyActivityStatsFilterDTO::fromArray(['date' => '2026-11-14']);
        $weeklyStats = new WeeklyActivityStatsItemDTO('2026-11-14', '2026-11-20', [], 0);

        $repository = Mockery::mock(ActivityLogRepositoryInterface::class);
        $repository->shouldReceive('getStats')->once()->with('departments')->andReturn($stats);
        $repository->shouldReceive('getWeeklyStats')->once()->with($weeklyFilter)->andReturn($weeklyStats);

        $this->assertSame($stats, (new GetActivityLogStatsAction($repository))->execute('departments'));
        $this->assertSame($weeklyStats, (new GetWeeklyActivityLogStatsAction($repository))->execute($weeklyFilter));
    }
}
