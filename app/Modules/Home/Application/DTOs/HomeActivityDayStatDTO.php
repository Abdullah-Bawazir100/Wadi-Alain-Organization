<?php

namespace App\Modules\Home\Application\DTOs;

/**
 * Immutable single-day summary inside the Home weekly activity breakdown.
 */
final readonly class HomeActivityDayStatDTO
{
    public function __construct(
        public string $day,
        public string $date,
        public int $total = 0,
    ) {}

    /**
     * @return array{
     *     day: string,
     *     date: string,
     *     total: int
     * }
     */
    public function toArray(): array
    {
        return [
            'day' => $this->day,
            'date' => $this->date,
            'total' => $this->total,
        ];
    }
}
