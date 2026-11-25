<?php

namespace App\Modules\Users\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Users\Application\Actions\CreateUserAttachmentAction;
use App\Modules\Users\Application\Actions\DeleteUserAttachmentAction;
use App\Modules\Users\Application\Actions\FindUserAttachmentAction;
use App\Modules\Users\Application\Actions\GetAllUserAttachmentsAction;
use App\Modules\Users\Application\Actions\GetUserAttachmentsAction;
use App\Modules\Users\Application\Actions\ServeUserAttachmentAction;
use App\Modules\Users\Application\Actions\UpdateUserAttachmentAction;
use App\Modules\Users\Application\DTOs\CreateUserAttachmentDTO;
use App\Modules\Users\Application\DTOs\UpdateUserAttachmentDTO;
use App\Modules\Users\Presentation\API\Requests\IndexUserAttachmentRequest;
use App\Modules\Users\Presentation\API\Requests\StoreUserAttachmentRequest;
use App\Modules\Users\Presentation\API\Requests\UpdateUserAttachmentRequest;
use App\Modules\Users\Presentation\API\Resources\UserAttachmentResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserAttachmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetAllUserAttachmentsAction $getAllUserAttachmentsAction,
        private readonly GetUserAttachmentsAction $getUserAttachmentsAction,
        private readonly FindUserAttachmentAction $findUserAttachmentAction,
        private readonly CreateUserAttachmentAction $createUserAttachmentAction,
        private readonly UpdateUserAttachmentAction $updateUserAttachmentAction,
        private readonly DeleteUserAttachmentAction $deleteUserAttachmentAction,
        private readonly ServeUserAttachmentAction $serveUserAttachmentAction,
    ) {}

    public function all(IndexUserAttachmentRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $attachments = $this->getAllUserAttachmentsAction->execute(
            search: isset($validated['search']) ? (string) $validated['search'] : null,
            userId: isset($validated['user_id']) ? (int) $validated['user_id'] : null,
            perPage: (int) ($validated['per_page'] ?? 15),
        );

        return $this->paginated(
            paginator: $attachments,
            resourceClass: UserAttachmentResource::class,
            message: 'تم جلب مرفقات جميع المستخدمين بنجاح.',
            statusCode: 200
        );
    }

    public function index(int $user, IndexUserAttachmentRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $attachments = $this->getUserAttachmentsAction->execute(
            userId: $user,
            search: isset($validated['search']) ? (string) $validated['search'] : null,
            perPage: (int) ($validated['per_page'] ?? 15),
        );

        return $this->paginated(
            paginator: $attachments,
            resourceClass: UserAttachmentResource::class,
            message: 'تم جلب مرفقات المستخدم بنجاح.',
            statusCode: 200
        );
    }

    public function store(int $user, StoreUserAttachmentRequest $request): JsonResponse
    {
        $dto = CreateUserAttachmentDTO::fromArray(
            userId: $user,
            data: $request->validated(),
            uploadedBy: $request->user()?->id,
        );

        $attachment = $this->createUserAttachmentAction->execute($dto);

        return $this->success(
            data: new UserAttachmentResource($attachment),
            message: 'تم رفع المرفق بنجاح.',
            statusCode: 201
        );
    }

    public function show(int $user, int $attachment): JsonResponse
    {
        $record = $this->findUserAttachmentAction->execute($user, $attachment);

        return $this->success(
            data: new UserAttachmentResource($record),
            message: 'تم جلب بيانات المرفق بنجاح.',
            statusCode: 200
        );
    }

    public function file(int $user, int $attachment, Request $request): StreamedResponse
    {
        return $this->serveUserAttachmentAction->execute(
            userId: $user,
            attachmentId: $attachment,
            download: $request->boolean('download'),
        );
    }

    public function update(int $user, int $attachment, UpdateUserAttachmentRequest $request): JsonResponse
    {
        $dto = UpdateUserAttachmentDTO::fromArray($request->validated());
        $updated = $this->updateUserAttachmentAction->execute($user, $attachment, $dto);

        return $this->success(
            data: new UserAttachmentResource($updated),
            message: 'تم تحديث المرفق بنجاح.',
            statusCode: 200
        );
    }

    public function destroy(int $user, int $attachment): JsonResponse
    {
        $this->deleteUserAttachmentAction->execute($user, $attachment);

        return $this->success(
            data: null,
            message: 'تم حذف المرفق بنجاح.',
            statusCode: 200
        );
    }
}
