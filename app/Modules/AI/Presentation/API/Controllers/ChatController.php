<?php

namespace App\Modules\AI\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AI\Application\DTOs\ChatRequestDTO;
use App\Modules\AI\Application\Services\AgentService;
use App\Modules\AI\Presentation\API\Requests\ChatRequest;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Laravel\Ai\Streaming\Events\Error as StreamErrorEvent;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall as StreamToolCallEvent;
use Laravel\Ai\Streaming\Events\ToolResult as StreamToolResultEvent;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ChatController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly AgentService $agentService,
    ) {}

    public function chat(ChatRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $dto = ChatRequestDTO::fromArray($request->validated());
        $result = $this->agentService->chat($user, $dto);

        return $this->success(
            data: [
                'conversation_id' => $result->conversationId,
                'message' => [
                    'id' => $result->messageId,
                    'role' => 'assistant',
                    'content' => $result->content,
                    'provider' => $result->provider,
                    'model' => $result->model,
                    'tool_calls' => $result->toolCalls,
                    'usage' => $result->usage,
                ],
            ],
            message: 'تم استلام رد المساعد بنجاح.',
            statusCode: 200,
        );
    }

    public function stream(ChatRequest $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        $dto = ChatRequestDTO::fromArray($request->validated());
        $prepared = $this->agentService->streamChat($user, $dto);
        $stream = $prepared['stream'];
        $provider = $prepared['provider'];
        $model = $prepared['model'];

        return response()->stream(function () use ($stream, $provider, $model): void {
            $emit = static function (string $event, array $payload): void {
                echo "event: {$event}\n";
                echo 'data: '.(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')."\n\n";

                if (ob_get_level() > 0) {
                    @ob_flush();
                }

                @flush();
            };

            $metaSent = false;

            try {
                foreach ($stream as $event) {
                    if (connection_aborted() !== 0) {
                        break;
                    }

                    if (! $metaSent && ($event instanceof StreamStart || $stream->conversationId !== null)) {
                        $metaSent = true;
                        $emit('meta', [
                            'conversation_id' => $stream->conversationId,
                            'provider' => $provider,
                            'model' => $model,
                        ]);
                    }

                    if ($event instanceof TextDelta) {
                        $emit('delta', [
                            'delta' => $event->delta,
                        ]);
                    } elseif ($event instanceof StreamToolCallEvent) {
                        $emit('tool_call', [
                            'tool_id' => $event->toolCall->id,
                            'tool_name' => $event->toolCall->name,
                            'arguments' => $event->toolCall->arguments,
                        ]);
                    } elseif ($event instanceof StreamToolResultEvent) {
                        $emit('tool_result', [
                            'tool_id' => $event->toolResult->id,
                            'tool_name' => $event->toolResult->name,
                            'successful' => $event->successful,
                        ]);
                    } elseif ($event instanceof StreamErrorEvent) {
                        $emit('error', [
                            'code' => 'AI_STREAM_ERROR',
                            'message' => 'تعذر إكمال البث من مزود الذكاء الاصطناعي.',
                        ]);

                        return;
                    } elseif ($event instanceof StreamEnd) {
                        // Final completed state will be emitted in 'done' below.
                    }
                }

                if (connection_aborted() !== 0) {
                    return;
                }

                $emit('done', [
                    'conversation_id' => $stream->conversationId,
                    'message_id' => $stream->assistantMessageId,
                    'content' => (string) ($stream->text ?? ''),
                    'provider' => $provider,
                    'model' => $model,
                    'usage' => [
                        'input_tokens' => (int) ($stream->usage?->inputTokens ?? 0),
                        'output_tokens' => (int) ($stream->usage?->outputTokens ?? 0),
                    ],
                ]);
            } catch (Throwable $exception) {
                $mapped = $this->agentService->mapProviderException($exception, $provider, $model);

                $emit('error', [
                    'code' => is_array($mapped->errors()) ? ($mapped->errors()['code'] ?? 'AI_STREAM_ERROR') : 'AI_STREAM_ERROR',
                    'message' => $mapped->getMessage(),
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
