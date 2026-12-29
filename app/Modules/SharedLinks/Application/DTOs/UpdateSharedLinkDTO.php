<?php

namespace App\Modules\SharedLinks\Application\DTOs;

final readonly class UpdateSharedLinkDTO
{
    public function __construct(
        public string $shareUuid,
        public ?string $title = null,
        public bool $hasTitle = false,
        public ?int $durationHours = null,
        public ?bool $neverExpires = null,
        public ?bool $allowView = null,
        public ?bool $allowDownload = null,
        public bool $hasPassword = false,
        public ?string $password = null,
    ) {}
}
