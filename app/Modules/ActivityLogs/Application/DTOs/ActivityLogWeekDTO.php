<?php

namespace App\Modules\ActivityLogs\Application\DTOs;

use App\Modules\ActivityLogs\Domain\Exceptions\InvalidActivityLogWeekException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final readonly class ActivityLogWeekDTO
{
    public function __construct(
        public CarbonImmutable $startDate,
        public CarbonImmutable $endDate,
    ) {}

    public static function fromCarbon(CarbonImmutable $date): self
    {
        $startDate = $date->startOfWeek(CarbonInterface::SATURDAY)->startOfDay();
        $endDate = $startDate->addDays(6)->endOfDay();

        return new self(
            startDate: $startDate,
            endDate: $endDate,
        );
    }

    /**
     * Accepts a date string (YYYY-MM-DD, e.g. "2026-11-14")
     * or an ISO week string (YYYY-Www, e.g. "2026-W47").
     *
     * @throws InvalidActivityLogWeekException
     */
    public static function fromString(string $value): self
    {
        $normalized = strtoupper(trim($value));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $normalized)) {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $normalized);

            if ($parsed === false || $parsed->format('Y-m-d') !== $normalized) {
                throw new InvalidActivityLogWeekException;
            }

            return self::fromCarbon($parsed);
        }

        if (preg_match('/^(\d{4})-W(\d{2})$/', $normalized, $matches)) {
            $year = (int) $matches[1];
            $weekNumber = (int) $matches[2];
            $weeksInYear = CarbonImmutable::create($year, 12, 28)->isoWeeksInYear();

            if ($weekNumber < 1 || $weekNumber > $weeksInYear) {
                throw new InvalidActivityLogWeekException;
            }

            $date = CarbonImmutable::now()->setISODate($year, $weekNumber);

            return self::fromCarbon($date);
        }

        throw new InvalidActivityLogWeekException;
    }

    public function weekStartString(): string
    {
        return $this->startDate->toDateString();
    }

    public function weekEndString(): string
    {
        return $this->endDate->toDateString();
    }
}
