<?php

namespace App\Modules\Home\Application\DTOs;

/**
 * Immutable full-detail activity log entry for the Home recent_activities list.
 */
final readonly class HomeRecentActivityDTO
{
    /**
     * @param  array{type: string, id: int|string|null}|null  $subject
     * @param  array{type: string, id: int|string|null, name: string|null}|null  $causer
     * @param  array<string, mixed>|null  $changes
     * @param  array<string, mixed>|null  $properties
     */
    public function __construct(
        public int $id,
        public ?string $module,
        public ?string $event,
        public string $description,
        public ?array $subject = null,
        public ?array $causer = null,
        public ?array $changes = null,
        public ?array $properties = null,
        public ?string $createdAt = null,
        public ?string $timeAgo = null,
    ) {}

    /**
     * @return array{
     *     id: int,
     *     module: string|null,
     *     event: string|null,
     *     description: string,
     *     subject: array{type: string, id: int|string|null}|null,
     *     causer: array{type: string, id: int|string|null, name: string|null}|null,
     *     changes: array<string, mixed>|null,
     *     properties: array<string, mixed>|null,
     *     created_at: string|null,
     *     time_ago: string|null
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'module' => $this->module,
            'event' => $this->event,
            'description' => $this->description,
            'subject' => $this->subject,
            'causer' => $this->causer,
            'changes' => $this->changes,
            'properties' => $this->properties,
            'created_at' => $this->createdAt,
            'time_ago' => $this->timeAgo,
        ];
    }
}
