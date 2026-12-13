<?php

namespace App\Modules\AI\Presentation\API\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\ConversationMessage;

/**
 * @mixin ConversationMessage
 */
class ConversationMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $meta = is_array($this->meta) ? $this->meta : [];
        $usage = is_array($this->usage) ? $this->usage : [];
        $status = $this->status instanceof MessageStatus ? $this->status->value : (string) $this->status;

        $toolCalls = array_values(array_map(
            static fn (array $call): array => [
                'id' => (string) ($call['id'] ?? ''),
                'name' => (string) ($call['name'] ?? ''),
                'arguments' => is_array($call['arguments'] ?? null) ? $call['arguments'] : [],
                'failed' => (bool) ($call['failed'] ?? false),
            ],
            $this->tool_calls ?? [],
        ));

        return [
            'id' => (string) $this->id,
            'conversation_id' => (string) $this->conversation_id,
            'role' => (string) $this->role,
            'content' => (string) $this->content,
            'status' => $status,
            'provider' => $meta['provider'] ?? null,
            'model' => $meta['model'] ?? null,
            'usage' => $usage !== [] ? [
                'input_tokens' => (int) ($usage['input_tokens'] ?? 0),
                'output_tokens' => (int) ($usage['output_tokens'] ?? 0),
            ] : null,
            'tool_calls' => $toolCalls,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
