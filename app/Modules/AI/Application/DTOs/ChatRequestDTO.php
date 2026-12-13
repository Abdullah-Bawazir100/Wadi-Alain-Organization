<?php

namespace App\Modules\AI\Application\DTOs;

readonly class ChatRequestDTO
{
    public function __construct(
        public string $message,
        public ?string $conversationId = null,
        public ?string $provider = null,
        public ?string $model = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $conversationId = isset($data['conversation_id']) && trim((string) $data['conversation_id']) !== ''
            ? trim((string) $data['conversation_id'])
            : null;

        $provider = isset($data['provider']) && trim((string) $data['provider']) !== ''
            ? strtolower(trim((string) $data['provider']))
            : null;

        $model = isset($data['model']) && trim((string) $data['model']) !== ''
            ? trim((string) $data['model'])
            : null;

        return new self(
            message: trim((string) $data['message']),
            conversationId: $conversationId,
            provider: $provider,
            model: $model,
        );
    }
}
