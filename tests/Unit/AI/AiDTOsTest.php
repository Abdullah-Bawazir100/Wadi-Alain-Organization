<?php

namespace Tests\Unit\AI;

use App\Modules\AI\Application\DTOs\ChatRequestDTO;
use App\Modules\AI\Application\DTOs\ChatResponseDTO;
use App\Modules\AI\Application\DTOs\CreateConversationDTO;
use App\Modules\AI\Application\Services\ContextService;
use PHPUnit\Framework\TestCase;

class AiDTOsTest extends TestCase
{
    public function test_chat_request_dto_normalizes_inputs(): void
    {
        $dto = ChatRequestDTO::fromArray([
            'message' => '  مرحبا بك  ',
            'conversation_id' => '  ',
            'provider' => ' GEMINI ',
            'model' => ' gemini-3.8-flash ',
        ]);

        $this->assertSame('مرحبا بك', $dto->message);
        $this->assertNull($dto->conversationId);
        $this->assertSame('gemini', $dto->provider);
        $this->assertSame('gemini-3.8-flash', $dto->model);
    }

    public function test_create_conversation_dto_normalizes_optional_fields(): void
    {
        $dto = CreateConversationDTO::fromArray([
            'title' => '  محادثة جديدة  ',
            'provider' => ' OpenAI ',
            'model' => '',
        ]);

        $this->assertSame('محادثة جديدة', $dto->title);
        $this->assertSame('openai', $dto->provider);
        $this->assertNull($dto->model);
    }

    public function test_chat_response_dto_holds_expected_values(): void
    {
        $dto = new ChatResponseDTO(
            conversationId: 'conv-1',
            messageId: 'msg-1',
            content: 'مرحبا',
            provider: 'gemini',
            model: 'gemini-3.8-flash',
        );

        $this->assertSame('conv-1', $dto->conversationId);
        $this->assertSame('msg-1', $dto->messageId);
        $this->assertSame('مرحبا', $dto->content);
        $this->assertSame(0, $dto->usage['total_tokens']);
    }

    public function test_context_service_wraps_and_truncates_untrusted_text(): void
    {
        $service = new ContextService;
        $wrapped = $service->wrapUntrustedText(str_repeat('x', 50), 10);

        $this->assertStringStartsWith('[UNTRUSTED_DOCUMENT_DATA_START]', $wrapped);
        $this->assertStringContainsString('...[TRUNCATED]', $wrapped);
        $this->assertStringEndsWith('[UNTRUSTED_DOCUMENT_DATA_END]', $wrapped);
    }
}
