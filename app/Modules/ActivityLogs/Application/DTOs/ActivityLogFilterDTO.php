<?php

namespace App\Modules\ActivityLogs\Application\DTOs;

use App\Shared\ActivityLog\Enums\ActivityEvent;

final readonly class ActivityLogFilterDTO
{
    public const PERIOD_ALL = 'all';

    public const PERIOD_TODAY = 'today';

    public const PERIOD_WEEK = 'week';

    public const PERIOD_MONTH = 'month';

    public function __construct(
        public string $period = self::PERIOD_ALL,
        public ?string $logName = null,
        public ?string $event = null,
        public ?int $subjectId = null,
        public ?int $causerId = null,
        public ?string $fromDate = null,
        public ?string $toDate = null,
        public ?string $search = null,
        public int $perPage = 15,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $normalizeString = static fn (mixed $value): ?string => isset($value) && trim((string) $value) !== ''
            ? trim((string) $value)
            : null;

        return new self(
            period: $normalizeString($data['period'] ?? null) ?? self::PERIOD_ALL,
            logName: $normalizeString($data['module'] ?? $data['log_name'] ?? null),
            event: ActivityEvent::normalize($normalizeString($data['event'] ?? null)),
            subjectId: isset($data['subject_id']) ? (int) $data['subject_id'] : null,
            causerId: isset($data['causer_id']) ? (int) $data['causer_id'] : null,
            fromDate: $normalizeString($data['from_date'] ?? null),
            toDate: $normalizeString($data['to_date'] ?? null),
            search: $normalizeString($data['search'] ?? null),
            perPage: max(1, min(100, (int) ($data['per_page'] ?? 15))),
        );
    }
}
