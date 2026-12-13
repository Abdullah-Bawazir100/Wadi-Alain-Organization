<?php

namespace App\Modules\AI\Application\Services;

use App\Models\User;
use App\Modules\AI\Application\Agents\GeneralAssistant;
use App\Modules\AI\Application\DTOs\ChatRequestDTO;
use App\Modules\AI\Application\DTOs\ChatResponseDTO;
use App\Modules\AI\Domain\Exceptions\AiProviderException;
use App\Shared\Exceptions\DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Throwable;

class AgentService
{
    public function __construct(
        private readonly ProviderManager $providerManager,
        private readonly ConversationService $conversationService,
    ) {}

    public function chat(User $user, ChatRequestDTO $dto): ChatResponseDTO
    {
        $prepared = $this->prepareAssistant($user, $dto);
        $assistant = $prepared['assistant'];
        $provider = $prepared['provider'];
        $model = $prepared['model'];
        $timeout = $prepared['timeout'];

        try {
            $response = $assistant->prompt(
                prompt: $dto->message,
                provider: $provider,
                model: $model,
                timeout: $timeout,
            );
        } catch (DomainException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw $this->mapProviderException($exception, $provider, $model);
        }

        $conversationId = (string) ($response->conversationId ?? $dto->conversationId ?? '');

        if ($conversationId !== '') {
            $this->conversationService->syncProviderAndModel($conversationId, $provider, $model);
        }

        $inputTokens = (int) $response->usage->inputTokens;
        $outputTokens = (int) $response->usage->outputTokens;

        Log::info('AI assistant chat completed.', [
            'user_id' => $user->id,
            'conversation_id' => $conversationId,
            'provider' => $provider,
            'model' => $model,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
        ]);

        $toolCalls = $response->toolCalls
            ->map(static fn (ToolCall $toolCall): array => [
                'id' => (string) $toolCall->id,
                'name' => (string) $toolCall->name,
                'arguments' => $toolCall->arguments,
                'failed' => false,
            ])
            ->values()
            ->all();

        return new ChatResponseDTO(
            conversationId: $conversationId,
            messageId: $response->assistantMessageId,
            content: (string) $response->text,
            provider: $provider,
            model: $model,
            toolCalls: $toolCalls,
            usage: [
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'total_tokens' => $inputTokens + $outputTokens,
            ],
        );
    }

    /**
     * @return array{stream: StreamableAgentResponse, provider: string, model: string}
     */
    public function streamChat(User $user, ChatRequestDTO $dto): array
    {
        $prepared = $this->prepareAssistant($user, $dto);
        $assistant = $prepared['assistant'];
        $provider = $prepared['provider'];
        $model = $prepared['model'];
        $timeout = $prepared['timeout'];

        try {
            $stream = $assistant->stream(
                prompt: $dto->message,
                provider: $provider,
                model: $model,
                timeout: $timeout,
            );
        } catch (DomainException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw $this->mapProviderException($exception, $provider, $model);
        }

        $stream->then(function (StreamedAgentResponse $completed) use ($user, $provider, $model): void {
            if ($completed->conversationId !== null) {
                $this->conversationService->syncProviderAndModel($completed->conversationId, $provider, $model);
            }

            $inputTokens = (int) ($completed->usage?->inputTokens ?? 0);
            $outputTokens = (int) ($completed->usage?->outputTokens ?? 0);

            Log::info('AI assistant stream completed.', [
                'user_id' => $user->id,
                'conversation_id' => $completed->conversationId,
                'provider' => $provider,
                'model' => $model,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
            ]);
        });

        return [
            'stream' => $stream,
            'provider' => $provider,
            'model' => $model,
        ];
    }

    /**
     * @return array{assistant: GeneralAssistant, provider: string, model: string, timeout: int}
     */
    private function prepareAssistant(User $user, ChatRequestDTO $dto): array
    {
        $existingConversation = null;

        if ($dto->conversationId !== null) {
            $existingConversation = $this->conversationService->findOwnedConversation($dto->conversationId, $user);
        }

        $provider = $this->providerManager->resolveProvider(
            $dto->provider ?? ($existingConversation?->provider ?: null)
        );
        $model = $this->providerManager->resolveModel(
            $provider,
            $dto->model ?? ($existingConversation?->model ?: null)
        );

        $this->providerManager->ensureConfigured($provider);

        /** @var GeneralAssistant $assistant */
        $assistant = GeneralAssistant::make();

        if ($existingConversation !== null) {
            $assistant->continue($existingConversation->id, as: $user);
        } else {
            $assistant->forUser($user);
        }

        return [
            'assistant' => $assistant,
            'provider' => $provider,
            'model' => $model,
            'timeout' => max(5, (int) config('ai.assistant.timeout', 60)),
        ];
    }

    public function mapProviderException(Throwable $exception, string $provider, string $model): AiProviderException
    {
        Log::warning('AI provider invocation failed.', [
            'provider' => $provider,
            'model' => $model,
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
        ]);

        if ($exception instanceof RateLimitedException) {
            return new AiProviderException(
                message: 'تم تجاوز حد الطلبات لمزود الذكاء الاصطناعي حاليًا. يرجى المحاولة بعد قليل.',
                code: 429,
                errorCode: 'AI_RATE_LIMITED',
                previous: $exception,
            );
        }

        if ($exception instanceof ProviderOverloadedException) {
            return new AiProviderException(
                message: 'مزود الذكاء الاصطناعي يشهد ضغطًا مؤقتًا حاليًا. يرجى المحاولة بعد قليل.',
                code: 503,
                errorCode: 'AI_PROVIDER_UNAVAILABLE',
                previous: $exception,
            );
        }

        if ($exception instanceof ConnectionException) {
            return new AiProviderException(
                message: 'انتهت مهلة الاتصال بمزود الذكاء الاصطناعي أو تعذر الوصول إليه.',
                code: 504,
                errorCode: 'AI_PROVIDER_TIMEOUT',
                previous: $exception,
            );
        }

        if ($exception instanceof RequestException || $exception instanceof AiException) {
            return new AiProviderException(
                message: 'حدث خطأ أثناء معالجة الطلب لدى مزود الذكاء الاصطناعي.',
                code: 502,
                errorCode: 'AI_PROVIDER_ERROR',
                previous: $exception,
            );
        }

        return new AiProviderException(
            message: 'تعذر إتمام طلب المساعد الذكي حاليًا.',
            code: 500,
            errorCode: 'AI_INTERNAL_ERROR',
            previous: $exception,
        );
    }
}
