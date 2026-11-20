<?php

namespace App\Modules\ActivityLogs\Application\DTOs;

final readonly class WeeklyActivityStatsItemDTO
{
    /**
     * @param  list<DailyActivityStatsItemDTO>  $days
     */
    public function __construct(
        public string $weekStart,
        public string $weekEnd,
        public array $days,
        public int $weekTotal,
    ) {}

    /**
     * @return array{
     *     week_start: string,
     *     week_end: string,
     *     days: list<array<string, int|string>>,
     *     week_total: int
     * }
     */
    public function toArray(): array
    {
        return [
            'week_start' => $this->weekStart,
            'week_end' => $this->weekEnd,
            'days' => array_map(
                static fn (DailyActivityStatsItemDTO $day): array => $day->toArray(),
                $this->days
            ),
            'week_total' => $this->weekTotal,
        ];
    }
}
