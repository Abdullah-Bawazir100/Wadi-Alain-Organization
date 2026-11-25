<?php

namespace App\Modules\ActivityLogs\Application\DTOs;

final readonly class ActivityLogStatsDTO
{
    /**
     * @param  array<string, int>  $byModule
     * @param  array<string, int>  $byEvent
     */
    public function __construct(
        public int $total,
        public int $todayCount,
        public array $byModule,
        public array $byEvent,
    ) {}

    /**
     * @return array{
     *     total_logs: int,
     *     today_logs: int,
     *     by_module: array<string, int>,
     *     by_event: array<string, int>
     * }
     */
    public function toArray(): array
    {
        return [
            'total_logs' => $this->total,
            'today_logs' => $this->todayCount,
            'by_module' => $this->byModule,
            'by_event' => $this->byEvent,
        ];
    }
}
