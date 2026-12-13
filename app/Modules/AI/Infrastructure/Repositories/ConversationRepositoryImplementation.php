<?php

namespace App\Modules\AI\Infrastructure\Repositories;

use App\Models\User;
use App\Modules\AI\Domain\Contracts\ConversationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

class ConversationRepositoryImplementation implements ConversationRepositoryInterface
{
    public function paginateForUser(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return Conversation::query()
            ->where('participant_type', Conversation::participantType($user))
            ->where('participant_id', Conversation::participantKey($user))
            ->withCount('messages')
            ->orderByDesc('updated_at')
            ->paginate($perPage);
    }

    public function findById(string $conversationId): ?Conversation
    {
        return Conversation::query()
            ->withCount('messages')
            ->find($conversationId);
    }

    public function getMessages(string $conversationId, int $limit = 100): Collection
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversationId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function createForUser(User $user, string $title, string $provider, string $model): Conversation
    {
        $conversation = new Conversation;
        $conversation->forceFill([
            'id' => (string) Str::uuid7(),
            'participant_type' => Conversation::participantType($user),
            'participant_id' => Conversation::participantKey($user),
            'title' => $title,
            'provider' => $provider,
            'model' => $model,
        ]);
        $conversation->save();

        return $conversation->loadCount('messages');
    }

    public function updateProviderAndModel(string $conversationId, string $provider, string $model): void
    {
        Conversation::query()
            ->where('id', $conversationId)
            ->update([
                'provider' => $provider,
                'model' => $model,
                'updated_at' => now(),
            ]);
    }

    public function deleteConversation(string $conversationId): void
    {
        $connection = config('ai.conversations.connection');

        DB::connection($connection)->transaction(static function () use ($conversationId): void {
            ConversationMessage::query()
                ->where('conversation_id', $conversationId)
                ->delete();

            Conversation::query()
                ->where('id', $conversationId)
                ->delete();
        });
    }
}
