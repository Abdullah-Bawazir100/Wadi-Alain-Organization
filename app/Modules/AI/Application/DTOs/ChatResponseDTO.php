<?php

namespace App\Modules\AI\Application\DTOs;

readonly class ChatResponseDTO
{
    /**
     * @param  array<int, array{id: string, name: string, arguments: array<string, mixed>, failed: bool}>  $toolCalls
     * @param  array{input_tokens: int, output_tokens: int, total_tokens: int}  $usage
     */
    public function __construct(
        public string $conversationId,
        public ?string $messageId,
        public string $content,
        public string $provider,
        public string $model,
        public array $toolCalls = [],
        public array $usage = [
            'input_tokens' => 0,
            'output_tokens' => 0,
            'total_tokens' => 0,
        ],
    ) {}
}
