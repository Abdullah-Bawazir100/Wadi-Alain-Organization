<?php

namespace App\Modules\ActivityLogs\Application\DTOs;

final readonly class DailyActivityStatsItemDTO
{
    /**
     * @param  array<string, int>  $otherEvents
     */
    public function __construct(
        public string $day,
        public string $date,
        public int $created,
        public int $updated,
        public int $deleted,
        public int $activated,
        public int $deactivated,
        public array $otherEvents,
        public int $total,
    ) {}

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'day' => $this->day,
            'date' => $this->date,
            'created' => $this->created,
            'updated' => $this->updated,
            'deleted' => $this->deleted,
            'activated' => $this->activated,
            'deactivated' => $this->deactivated,
            ...$this->otherEvents,
            'total' => $this->total,
        ];
    }
}
