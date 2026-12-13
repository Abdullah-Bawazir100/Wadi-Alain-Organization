<?php

namespace App\Modules\AI\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AI\Application\DTOs\CreateConversationDTO;
use App\Modules\AI\Application\Services\ConversationService;
use App\Modules\AI\Presentation\API\Requests\CreateConversationRequest;
use App\Modules\AI\Presentation\API\Requests\IndexConversationRequest;
use App\Modules\AI\Presentation\API\Requests\ShowConversationRequest;
use App\Modules\AI\Presentation\API\Resources\ConversationMessageResource;
use App\Modules\AI\Presentation\API\Resources\ConversationResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly ConversationService $conversationService,
    ) {}

    public function index(IndexConversationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = (int) ($request->validated('per_page') ?? 15);

        $paginator = $this->conversationService->listForUser($user, $perPage);

        return $this->paginated(
            paginator: $paginator,
            resourceClass: ConversationResource::class,
            message: 'تم جلب المحادثات بنجاح.',
        );
    }

    public function store(CreateConversationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dto = CreateConversationDTO::fromArray($request->validated());

        $conversation = $this->conversationService->createForUser($user, $dto);

        return $this->success(
            data: new ConversationResource($conversation),
            message: 'تم إنشاء المحادثة بنجاح.',
            statusCode: 201,
        );
    }

    public function show(string $conversation, ShowConversationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $limit = (int) ($request->validated('limit') ?? 100);

        $details = $this->conversationService->getDetails($conversation, $user, $limit);

        return $this->success(
            data: [
                'conversation' => new ConversationResource($details['conversation']),
                'messages' => ConversationMessageResource::collection($details['messages'])->resolve($request),
            ],
            message: 'تم جلب تفاصيل المحادثة بنجاح.',
            statusCode: 200,
        );
    }

    public function destroy(string $conversation, Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->conversationService->deleteOwnedConversation($conversation, $user);

        return $this->success(
            data: null,
            message: 'تم حذف المحادثة بنجاح.',
            statusCode: 200,
        );
    }
}
