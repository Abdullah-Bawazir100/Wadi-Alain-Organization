<?php

namespace App\Modules\AI\Application\Services;

use App\Models\User;
use App\Modules\AI\Application\DTOs\CreateConversationDTO;
use App\Modules\AI\Domain\Contracts\ConversationRepositoryInterface;
use App\Modules\AI\Domain\Exceptions\ConversationNotFoundException;
use App\Modules\AI\Domain\Exceptions\UnauthorizedConversationAccessException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

class ConversationService
{
    public function __construct(
        private readonly ConversationRepositoryInterface $conversationRepository,
        private readonly ProviderManager $providerManager,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Conversation>
     */
    public function listForUser(User $user, int $perPage = 15): LengthAwarePaginator
    {
        $clampedPerPage = max(1, min(50, $perPage));

        return $this->conversationRepository->paginateForUser($user, $clampedPerPage);
    }

    public function createForUser(User $user, CreateConversationDTO $dto): Conversation
    {
        $provider = $this->providerManager->resolveProvider($dto->provider);
        $model = $this->providerManager->resolveModel($provider, $dto->model);
        $title = $dto->title !== null ? Str::limit($dto->title, 120) : 'محادثة جديدة';

        return $this->conversationRepository->createForUser($user, $title, $provider, $model);
    }

    /**
     * @throws ConversationNotFoundException
     * @throws UnauthorizedConversationAccessException
     */
    public function findOwnedConversation(string $conversationId, User $user): Conversation
    {
        $conversation = $this->conversationRepository->findById($conversationId);

        if ($conversation === null) {
            throw new ConversationNotFoundException;
        }

        $isOwner = $conversation->participant_type === Conversation::participantType($user)
            && (string) $conversation->participant_id === (string) Conversation::participantKey($user);

        if (! $isOwner) {
            throw new UnauthorizedConversationAccessException;
        }

        return $conversation;
    }

    /**
     * @return array{conversation: Conversation, messages: Collection<int, ConversationMessage>}
     *
     * @throws ConversationNotFoundException
     * @throws UnauthorizedConversationAccessException
     */
    public function getDetails(string $conversationId, User $user, int $messageLimit = 100): array
    {
        $conversation = $this->findOwnedConversation($conversationId, $user);
        $messages = $this->conversationRepository->getMessages($conversation->id, max(1, min(200, $messageLimit)));

        return [
            'conversation' => $conversation,
            'messages' => $messages,
        ];
    }

    /**
     * @throws ConversationNotFoundException
     * @throws UnauthorizedConversationAccessException
     */
    public function deleteOwnedConversation(string $conversationId, User $user): void
    {
        $conversation = $this->findOwnedConversation($conversationId, $user);

        $this->conversationRepository->deleteConversation($conversation->id);
    }

    public function syncProviderAndModel(string $conversationId, string $provider, string $model): void
    {
        $this->conversationRepository->updateProviderAndModel($conversationId, $provider, $model);
    }
}
