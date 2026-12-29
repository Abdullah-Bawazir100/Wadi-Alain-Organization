<?php

namespace App\Modules\SharedLinks\Application\DTOs;

use App\Modules\SharedLinks\Domain\Enums\ShareResourceType;

final readonly class CreateSharedLinkDTO
{
    public function __construct(
        public ShareResourceType $resourceType,
        public int $resourceId,
        public ?int $durationHours = null,
        public bool $allowView = true,
        public ?bool $allowDownload = null,
        public ?string $password = null,
        public ?string $title = null,
        public bool $neverExpires = false,
    ) {}
}
