<?php

namespace App\Modules\AI\Application\Agents;

use App\Models\User;
use App\Modules\AI\Application\Prompts\GeneralAssistantPrompt;
use App\Modules\AI\Application\Services\ContextService;
use App\Modules\AI\Application\Services\ProviderManager;
use App\Modules\AI\Application\Tools\AbstractReadOnlyTool;
use App\Modules\AI\Application\Tools\GetCurrentUserTool;
use App\Modules\AI\Application\Tools\GetRecordDetailsTool;
use App\Modules\AI\Application\Tools\GetStatisticsTool;
use App\Modules\AI\Application\Tools\SearchDocumentsTool;
use App\Modules\AI\Application\Tools\SearchRecordsTool;
use App\Modules\AI\Application\Tools\SummarizeDataTool;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use RuntimeException;

class GeneralAssistant implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    public function __construct(
        private readonly ContextService $contextService,
        private readonly ProviderManager $providerManager,
        private readonly GetCurrentUserTool $getCurrentUserTool,
        private readonly SearchRecordsTool $searchRecordsTool,
        private readonly GetRecordDetailsTool $getRecordDetailsTool,
        private readonly GetStatisticsTool $getStatisticsTool,
        private readonly SearchDocumentsTool $searchDocumentsTool,
        private readonly SummarizeDataTool $summarizeDataTool,
    ) {}

    public function instructions(): string
    {
        return GeneralAssistantPrompt::build($this->resolveActor(), $this->contextService);
    }

    /**
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        $actor = $this->resolveActor();

        /** @var list<AbstractReadOnlyTool> $candidates */
        $candidates = [
            $this->getCurrentUserTool,
            $this->searchRecordsTool,
            $this->getRecordDetailsTool,
            $this->getStatisticsTool,
            $this->searchDocumentsTool,
            $this->summarizeDataTool,
        ];

        $tools = [];

        foreach ($candidates as $tool) {
            if ($tool->isAvailableFor($actor)) {
                $tools[] = $tool->forActor($actor);
            }
        }

        return $tools;
    }

    public function provider(): string
    {
        return $this->providerManager->defaultProvider();
    }

    public function model(): string
    {
        return $this->providerManager->resolveModel($this->provider());
    }

    public function maxSteps(): int
    {
        return max(1, (int) config('ai.assistant.max_steps', 8));
    }

    public function maxTokens(): int
    {
        return max(1, (int) config('ai.assistant.max_tokens', 4096));
    }

    public function temperature(): float
    {
        return (float) config('ai.assistant.temperature', 0.3);
    }

    public function timeout(): int
    {
        return max(5, (int) config('ai.assistant.timeout', 60));
    }

    protected function maxConversationMessages(): int
    {
        return max(1, (int) config('ai.assistant.max_context_messages', 40));
    }

    private function resolveActor(): User
    {
        $participant = $this->conversationParticipant();

        if (! $participant instanceof User) {
            throw new RuntimeException('يجب ربط المساعد الذكي بمستخدم مصادق عليه قبل استدعائه.');
        }

        return $participant;
    }
}
