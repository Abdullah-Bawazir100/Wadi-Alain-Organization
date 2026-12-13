<?php

namespace App\Modules\AI\Domain\Contracts;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

interface ConversationRepositoryInterface
{
    /**
     * @return LengthAwarePaginator<int, Conversation>
     */
    public function paginateForUser(User $user, int $perPage = 15): LengthAwarePaginator;

    public function findById(string $conversationId): ?Conversation;

    /**
     * @return Collection<int, ConversationMessage>
     */
    public function getMessages(string $conversationId, int $limit = 100): Collection;

    public function createForUser(User $user, string $title, string $provider, string $model): Conversation;

    public function updateProviderAndModel(string $conversationId, string $provider, string $model): void;

    public function deleteConversation(string $conversationId): void;
}
