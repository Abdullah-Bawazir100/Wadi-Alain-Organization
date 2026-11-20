<?php

namespace App\Modules\ActivityLogs\Application\DTOs;

use Carbon\CarbonImmutable;

final readonly class WeeklyActivityStatsFilterDTO
{
    public function __construct(
        public ActivityLogWeekDTO $week,
        public ?string $logName = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $module = $data['module'] ?? $data['log_name'] ?? null;
        $logName = is_string($module) && trim($module) !== '' ? trim($module) : null;

        if (isset($data['date']) && trim((string) $data['date']) !== '') {
            $week = ActivityLogWeekDTO::fromString((string) $data['date']);
        } else {
            $weekOffset = max(0, (int) ($data['week_offset'] ?? 0));
            $referenceDate = CarbonImmutable::now()->subWeeks($weekOffset);
            $week = ActivityLogWeekDTO::fromCarbon($referenceDate);
        }

        return new self(
            week: $week,
            logName: $logName,
        );
    }
}
