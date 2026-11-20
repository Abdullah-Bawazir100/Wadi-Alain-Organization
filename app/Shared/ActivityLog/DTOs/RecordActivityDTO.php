<?php

namespace App\Shared\ActivityLog\DTOs;

use Illuminate\Database\Eloquent\Model;

final readonly class RecordActivityDTO
{
    /**
     * @param  array<string, mixed>  $properties
     * @param  array<string, mixed>  $changes
     */
    public function __construct(
        public string $logName,
        public string $event,
        public string $description,
        public ?Model $subject = null,
        public ?Model $causer = null,
        public array $properties = [],
        public array $changes = [],
    ) {}
}
