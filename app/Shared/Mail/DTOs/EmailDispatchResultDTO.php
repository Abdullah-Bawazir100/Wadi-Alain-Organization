<?php

namespace App\Shared\Mail\DTOs;

use Carbon\CarbonImmutable;

final readonly class EmailDispatchResultDTO
{
    public function __construct(
        public string $provider,
        public ?string $messageId,
        public CarbonImmutable $sentAt,
    ) {}
}
