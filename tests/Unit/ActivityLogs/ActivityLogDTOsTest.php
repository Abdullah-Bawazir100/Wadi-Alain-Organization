<?php

namespace Tests\Unit\ActivityLogs;

use App\Modules\ActivityLogs\Application\DTOs\ActivityLogFilterDTO;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogWeekDTO;
use App\Modules\ActivityLogs\Application\DTOs\DailyActivityStatsItemDTO;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsFilterDTO;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsItemDTO;
use App\Modules\ActivityLogs\Domain\Exceptions\InvalidActivityLogWeekException;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use PHPUnit\Framework\TestCase;

class ActivityLogDTOsTest extends TestCase
{
    public function test_activity_log_week_dto_resolves_saturday_to_friday_from_any_date_in_week(): void
    {
        // Wednesday 2026-11-18 falls in Saturday 2026-11-14 -> Friday 2026-11-20
        $week = ActivityLogWeekDTO::fromString('2026-11-18');

        $this->assertSame('2026-11-14', $week->weekStartString());
        $this->assertSame('2026-11-20', $week->weekEndString());
        $this->assertSame('00:00:00', $week->startDate->format('H:i:s'));
        $this->assertSame('23:59:59', $week->endDate->format('H:i:s'));
    }

    public function test_activity_log_week_dto_supports_iso_week_format(): void
    {
        $week = ActivityLogWeekDTO::fromString('2026-W47');

        $this->assertSame('2026-11-14', $week->weekStartString());
        $this->assertSame('2026-11-20', $week->weekEndString());
    }

    public function test_activity_log_week_dto_throws_on_invalid_input(): void
    {
        $this->expectException(InvalidActivityLogWeekException::class);
        $this->expectExceptionCode(422);

        ActivityLogWeekDTO::fromString('2026-02-31');
    }

    public function test_activity_log_filter_dto_normalizes_and_clamps_values(): void
    {
        $defaultFilter = ActivityLogFilterDTO::fromArray([]);
        $this->assertSame(ActivityLogFilterDTO::PERIOD_ALL, $defaultFilter->period);

        $filter = ActivityLogFilterDTO::fromArray([
            'period' => 'month',
            'module' => ' departments ',
            'event' => ' إنشاء ',
            'subject_id' => '5',
            'search' => '   ',
            'per_page' => 250,
        ]);

        $this->assertSame('month', $filter->period);
        $this->assertSame('departments', $filter->logName);
        $this->assertSame('created', $filter->event);
        $this->assertSame(5, $filter->subjectId);
        $this->assertNull($filter->search);
        $this->assertSame(100, $filter->perPage);

        $allEventsFilter = ActivityLogFilterDTO::fromArray([
            'event' => 'all',
        ]);
        $this->assertNull($allEventsFilter->event);
    }

    public function test_weekly_activity_stats_filter_dto_parses_date_and_module(): void
    {
        $filter = WeeklyActivityStatsFilterDTO::fromArray([
            'date' => '2026-11-18',
            'module' => 'departments',
        ]);

        $this->assertSame('departments', $filter->logName);
        $this->assertSame('2026-11-14', $filter->week->weekStartString());
        $this->assertSame('2026-11-20', $filter->week->weekEndString());
    }

    public function test_daily_and_weekly_stats_dtos_include_core_and_custom_events(): void
    {
        $day = new DailyActivityStatsItemDTO(
            day: 'السبت',
            date: '2026-11-14',
            created: 2,
            updated: 1,
            deleted: 0,
            activated: 1,
            deactivated: 1,
            otherEvents: ['archived' => 3],
            total: 8,
        );

        $weekly = new WeeklyActivityStatsItemDTO(
            weekStart: '2026-11-14',
            weekEnd: '2026-11-20',
            days: [$day],
            weekTotal: 8,
        );

        $this->assertSame([
            'week_start' => '2026-11-14',
            'week_end' => '2026-11-20',
            'days' => [[
                'day' => 'السبت',
                'date' => '2026-11-14',
                'created' => 2,
                'updated' => 1,
                'deleted' => 0,
                'activated' => 1,
                'deactivated' => 1,
                'archived' => 3,
                'total' => 8,
            ]],
            'week_total' => 8,
        ], $weekly->toArray());
    }

    public function test_activity_event_enum_returns_arabic_labels(): void
    {
        $options = ActivityEvent::options();
        $this->assertCount(count(ActivityEvent::cases()), $options);

        foreach (ActivityEvent::cases() as $index => $case) {
            $this->assertSame($case, ActivityEvent::resolve($case->value));
            $this->assertSame($case, ActivityEvent::resolve($case->label()));
            $this->assertSame($case->value, ActivityEvent::normalize($case->label()));
            $this->assertSame([
                'value' => $case->value,
                'label' => $case->label(),
            ], $options[$index]);
        }

        $this->assertNull(ActivityEvent::resolve('unknown_event'));
        $this->assertNull(ActivityEvent::normalize('all'));
        $this->assertNull(ActivityEvent::normalize('الكل'));
        $this->assertSame('custom_event', ActivityEvent::labelFor('custom_event'));
        $this->assertNull(ActivityEvent::labelFor(null));
    }
}
