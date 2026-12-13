<?php

namespace Tests\Feature\AI;

use App\Models\User;
use App\Modules\AI\Application\Agents\GeneralAssistant;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgentApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = $this->actingAsSuperAdmin();

        config()->set('ai.default', 'gemini');
        config()->set('ai.assistant.model', 'gemini-3.8-flash');
        config()->set('ai.assistant.provider_models.gemini', 'gemini-3.8-flash');
        config()->set('ai.providers.gemini.key', 'test-gemini-key-placeholder');
        config()->set('ai.conversations.generate_title', false);
    }

    public function test_unauthenticated_user_cannot_access_agent_endpoints(): void
    {
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/agent/chat', ['message' => 'مرحبا'])->assertUnauthorized();
        $this->getJson('/api/v1/agent/conversations')->assertUnauthorized();
        $this->getJson('/api/v1/agent/settings')->assertUnauthorized();
    }

    public function test_inactive_user_cannot_access_agent_endpoints(): void
    {
        $inactive = User::withoutEvents(fn () => User::factory()->create([
            'is_active' => false,
            'must_change_password' => false,
        ]));
        Sanctum::actingAs($inactive, ['*']);

        $this->postJson('/api/v1/agent/chat', ['message' => 'مرحبا'])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ACCOUNT_DEACTIVATED');
    }

    public function test_settings_endpoint_exposes_safe_config_without_api_keys(): void
    {
        config()->set('ai.providers.gemini.key', 'SECRET_SHOULD_NEVER_APPEAR_IN_RESPONSE');

        $response = $this->getJson('/api/v1/agent/settings');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.default_provider', 'gemini')
            ->assertJsonPath('data.default_model', 'gemini-3.8-flash')
            ->assertJsonPath('data.streaming_supported', true);

        $this->assertStringNotContainsString('SECRET_SHOULD_NEVER_APPEAR_IN_RESPONSE', $response->getContent());
    }

    public function test_chat_creates_conversation_persists_messages_and_continues_context(): void
    {
        GeneralAssistant::fake([
            'أهلاً بك! كيف يمكنني مساعدتك اليوم؟',
            'بالتأكيد، لقد استكملت المحادثة السابقة بنجاح.',
        ]);

        $first = $this->postJson('/api/v1/agent/chat', [
            'message' => 'مرحبًا، أريد مساعدة حول النظام',
        ]);

        $first->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.message.role', 'assistant')
            ->assertJsonPath('data.message.content', 'أهلاً بك! كيف يمكنني مساعدتك اليوم؟')
            ->assertJsonPath('data.message.provider', 'gemini')
            ->assertJsonPath('data.message.model', 'gemini-3.8-flash');

        $conversationId = $first->json('data.conversation_id');
        $this->assertNotEmpty($conversationId);

        $this->assertDatabaseHas('agent_conversations', [
            'id' => $conversationId,
            'participant_id' => $this->admin->id,
            'provider' => 'gemini',
            'model' => 'gemini-3.8-flash',
        ]);

        $second = $this->postJson('/api/v1/agent/chat', [
            'conversation_id' => $conversationId,
            'message' => 'أكمل ما بدأناه',
        ]);

        $second->assertOk()
            ->assertJsonPath('data.conversation_id', $conversationId)
            ->assertJsonPath('data.message.content', 'بالتأكيد، لقد استكملت المحادثة السابقة بنجاح.');

        $this->assertSame(
            4,
            ConversationMessage::query()->where('conversation_id', $conversationId)->count()
        );

        GeneralAssistant::assertPromptedTimes(2);
    }

    public function test_chat_executes_tool_call_and_persists_tool_call_history(): void
    {
        GeneralAssistant::fake([
            new ToolCall('call-stats-1', 'get_statistics', ['scope' => 'users']),
            'يوجد مستخدم واحد نشط حاليًا في النظام.',
        ]);

        $response = $this->postJson('/api/v1/agent/chat', [
            'message' => 'كم عدد المستخدمين في النظام؟',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.message.content', 'يوجد مستخدم واحد نشط حاليًا في النظام.');

        $conversationId = $response->json('data.conversation_id');

        $details = $this->getJson("/api/v1/agent/conversations/{$conversationId}");
        $details->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.messages');

        $assistantMessage = collect($details->json('data.messages'))->firstWhere('role', 'assistant');
        $this->assertNotNull($assistantMessage);
        $this->assertSame('get_statistics', $assistantMessage['tool_calls'][0]['name'] ?? null);
    }

    public function test_conversations_crud_and_ownership_isolation(): void
    {
        $createResponse = $this->postJson('/api/v1/agent/conversations', [
            'title' => 'استفسار عن الأقسام',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'استفسار عن الأقسام')
            ->assertJsonPath('data.provider', 'gemini');

        $conversationId = (string) $createResponse->json('data.id');

        $listResponse = $this->getJson('/api/v1/agent/conversations');
        $listResponse->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $conversationId);

        // Another authenticated user MUST NOT view, continue, or delete the conversation.
        $otherUser = User::withoutEvents(fn () => User::factory()->create(['must_change_password' => false]));
        $otherUser->givePermissionTo(SystemPermission::USERS_VIEW->value);
        Sanctum::actingAs($otherUser, ['*']);

        $this->getJson('/api/v1/agent/conversations')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson("/api/v1/agent/conversations/{$conversationId}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'CONVERSATION_ACCESS_DENIED');

        GeneralAssistant::fake(['لن يصل']);
        $this->postJson('/api/v1/agent/chat', [
            'conversation_id' => $conversationId,
            'message' => 'محاولة اختراق محادثة غيري',
        ])->assertForbidden();

        $this->deleteJson("/api/v1/agent/conversations/{$conversationId}")
            ->assertForbidden();

        // Owner deletes their own conversation cleanly.
        Sanctum::actingAs($this->admin, ['*']);
        $this->deleteJson("/api/v1/agent/conversations/{$conversationId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNull(Conversation::query()->find($conversationId));
    }

    public function test_chat_validates_message_and_provider(): void
    {
        $this->postJson('/api/v1/agent/chat', [
            'message' => '',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/agent/chat', [
            'message' => str_repeat('a', 5000),
        ])->assertUnprocessable();

        $this->postJson('/api/v1/agent/chat', [
            'message' => 'مرحبا',
            'provider' => 'unknown_provider',
        ])->assertUnprocessable();
    }

    public function test_chat_returns_safe_error_when_api_key_is_missing(): void
    {
        config()->set('ai.providers.gemini.key', '');

        $response = $this->postJson('/api/v1/agent/chat', [
            'message' => 'مرحبا',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.code', 'AI_PROVIDER_NOT_CONFIGURED');
    }

    public function test_chat_handles_provider_failure_without_leaking_secrets_or_stack_traces(): void
    {
        config()->set('ai.providers.gemini.key', 'AIzaSyFakeSecretNeverLeak12345');

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'error' => [
                    'code' => 'service_unavailable',
                    'message' => 'Service temporarily unavailable',
                ],
            ], 503),
        ]);

        $response = $this->postJson('/api/v1/agent/chat', [
            'message' => 'اختبار تعطل المزود',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.code', 'AI_PROVIDER_UNAVAILABLE');

        $body = $response->getContent();
        $this->assertStringNotContainsString('AIzaSyFakeSecretNeverLeak12345', $body);
        $this->assertStringNotContainsString('GeminiGateway', $body);
    }

    public function test_chat_can_connect_to_mocked_gemini_http_endpoint_end_to_end(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
                'id' => 'inter-123',
                'model' => 'gemini-3.8-flash',
                'status' => 'completed',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            ['type' => 'text', 'text' => 'تم الاتصال بنموذج Gemini بنجاح.'],
                        ],
                    ],
                ],
                'usage' => [
                    'total_input_tokens' => 25,
                    'total_output_tokens' => 12,
                ],
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/agent/chat', [
            'message' => 'اختبار الاتصال الحقيقي عبر HTTP',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.message.content', 'تم الاتصال بنموذج Gemini بنجاح.')
            ->assertJsonPath('data.message.usage.input_tokens', 25)
            ->assertJsonPath('data.message.usage.output_tokens', 12);
    }

    public function test_chat_stream_emits_sse_events_and_persists_completed_message(): void
    {
        GeneralAssistant::fake([
            'رد متدفق عبر SSE بنجاح',
        ]);

        $response = $this->post('/api/v1/agent/chat/stream', [
            'message' => 'اختبر البث المباشر',
        ], [
            'Accept' => 'text/event-stream',
        ]);

        $response->assertOk();
        $this->assertStringContainsString('text/event-stream', (string) $response->headers->get('Content-Type'));

        $content = $response->streamedContent();

        $this->assertStringContainsString("event: meta\n", $content);
        $this->assertStringContainsString("event: delta\n", $content);
        $this->assertStringContainsString("event: done\n", $content);
        $this->assertStringContainsString('رد متدفق عبر SSE بنجاح', $content);

        $this->assertSame(1, Conversation::query()->count());
        $this->assertDatabaseHas('agent_conversation_messages', [
            'role' => 'assistant',
            'content' => 'رد متدفق عبر SSE بنجاح',
        ]);
    }
}
