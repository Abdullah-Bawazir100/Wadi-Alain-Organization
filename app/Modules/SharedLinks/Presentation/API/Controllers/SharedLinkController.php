<?php

namespace App\Modules\SharedLinks\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\SharedLinks\Application\Actions\CreateSharedLinkAction;
use App\Modules\SharedLinks\Application\Actions\ListSharedLinksAction;
use App\Modules\SharedLinks\Application\Actions\RevokeSharedLinkAction;
use App\Modules\SharedLinks\Application\Actions\UpdateSharedLinkAction;
use App\Modules\SharedLinks\Application\DTOs\CreateSharedLinkDTO;
use App\Modules\SharedLinks\Application\DTOs\SharedLinkFilterDTO;
use App\Modules\SharedLinks\Application\DTOs\UpdateSharedLinkDTO;
use App\Modules\SharedLinks\Domain\Enums\ShareResourceType;
use App\Modules\SharedLinks\Presentation\API\Requests\CreateSharedLinkRequest;
use App\Modules\SharedLinks\Presentation\API\Requests\ListSharedLinksRequest;
use App\Modules\SharedLinks\Presentation\API\Requests\UpdateSharedLinkRequest;
use App\Modules\SharedLinks\Presentation\API\Resources\SharedLinkResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SharedLinkController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly CreateSharedLinkAction $createSharedLinkAction,
        private readonly ListSharedLinksAction $listSharedLinksAction,
        private readonly UpdateSharedLinkAction $updateSharedLinkAction,
        private readonly RevokeSharedLinkAction $revokeSharedLinkAction,
    ) {}

    public function index(ListSharedLinksRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $filter = SharedLinkFilterDTO::fromArray($request->validated());
        $paginator = $this->listSharedLinksAction->execute($filter, $actor);

        return $this->paginated(
            paginator: $paginator,
            resourceClass: SharedLinkResource::class,
            message: 'تم جلب روابط المشاركة بنجاح.',
        );
    }

    public function store(CreateSharedLinkRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $dto = new CreateSharedLinkDTO(
            resourceType: ShareResourceType::from((string) $validated['resource_type']),
            resourceId: (int) $validated['resource_id'],
            durationHours: isset($validated['duration_hours']) ? (int) $validated['duration_hours'] : null,
            allowView: $request->has('allow_view') ? $request->boolean('allow_view') : true,
            allowDownload: $request->has('allow_download') ? $request->boolean('allow_download') : null,
            password: isset($validated['password']) && is_string($validated['password']) ? $validated['password'] : null,
            title: isset($validated['title']) && is_string($validated['title']) ? $validated['title'] : null,
            neverExpires: $request->boolean('never_expires'),
        );

        $result = $this->createSharedLinkAction->execute($dto, $actor);

        return $this->success(
            data: new SharedLinkResource($result['shared_link'], $result['share_url']),
            message: 'تم إنشاء رابط المشاركة بنجاح.',
            statusCode: 201,
        );
    }

    public function update(string $share, UpdateSharedLinkRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $dto = new UpdateSharedLinkDTO(
            shareUuid: $share,
            title: isset($validated['title']) && is_string($validated['title']) ? $validated['title'] : null,
            hasTitle: $request->has('title'),
            durationHours: isset($validated['duration_hours']) ? (int) $validated['duration_hours'] : null,
            neverExpires: $request->has('never_expires') ? $request->boolean('never_expires') : null,
            allowView: $request->has('allow_view') ? $request->boolean('allow_view') : null,
            allowDownload: $request->has('allow_download') ? $request->boolean('allow_download') : null,
            hasPassword: $request->has('password'),
            password: isset($validated['password']) && is_string($validated['password']) ? $validated['password'] : null,
        );

        $updated = $this->updateSharedLinkAction->execute($dto, $actor);

        return $this->success(
            data: new SharedLinkResource($updated),
            message: 'تم تحديث إعدادات رابط المشاركة بنجاح.',
            statusCode: 200,
        );
    }

    public function destroy(string $share, Request $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $revoked = $this->revokeSharedLinkAction->execute($share, $actor);

        return $this->success(
            data: new SharedLinkResource($revoked),
            message: 'تم إلغاء رابط المشاركة بنجاح.',
            statusCode: 200,
        );
    }
}
