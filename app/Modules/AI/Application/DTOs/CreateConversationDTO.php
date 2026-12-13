<?php

namespace App\Modules\AI\Application\DTOs;

readonly class CreateConversationDTO
{
    public function __construct(
        public ?string $title = null,
        public ?string $provider = null,
        public ?string $model = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $title = isset($data['title']) && trim((string) $data['title']) !== ''
            ? trim((string) $data['title'])
            : null;

        $provider = isset($data['provider']) && trim((string) $data['provider']) !== ''
            ? strtolower(trim((string) $data['provider']))
            : null;

        $model = isset($data['model']) && trim((string) $data['model']) !== ''
            ? trim((string) $data['model'])
            : null;

        return new self(
            title: $title,
            provider: $provider,
            model: $model,
        );
    }
}
