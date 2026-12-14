<?php

namespace App\Modules\Home\Application\DTOs;

/**
 * Immutable current-week activity log statistics payload for the Home overview.
 */
final readonly class HomeActivityWeeklyStatsDTO
{
    /**
     * @param  list<HomeActivityDayStatDTO>  $days
     */
    public function __construct(
        public string $weekStart = '',
        public string $weekEnd = '',
        public int $weekTotal = 0,
        public array $days = [],
    ) {}

    /**
     * @return array{
     *     week_start: string,
     *     week_end: string,
     *     week_total: int,
     *     days: list<array{day: string, date: string, total: int}>
     * }
     */
    public function toArray(): array
    {
        return [
            'week_start' => $this->weekStart,
            'week_end' => $this->weekEnd,
            'week_total' => $this->weekTotal,
            'days' => array_map(
                static fn (HomeActivityDayStatDTO $day): array => $day->toArray(),
                $this->days,
            ),
        ];
    }
}
