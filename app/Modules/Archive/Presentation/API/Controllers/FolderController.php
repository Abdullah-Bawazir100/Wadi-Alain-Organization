<?php

namespace App\Modules\Archive\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Archive\Application\Actions\CreateFolderAction;
use App\Modules\Archive\Application\Actions\GetFolderDetailsAction;
use App\Modules\Archive\Application\Actions\ListFoldersAction;
use App\Modules\Archive\Application\Actions\MoveFolderAction;
use App\Modules\Archive\Application\Actions\SoftDeleteFoldersAction;
use App\Modules\Archive\Application\Actions\UpdateFolderAction;
use App\Modules\Archive\Application\DTOs\CreateFolderDTO;
use App\Modules\Archive\Application\DTOs\FolderFilterDTO;
use App\Modules\Archive\Application\DTOs\MoveFolderDTO;
use App\Modules\Archive\Application\DTOs\SoftDeleteFoldersDTO;
use App\Modules\Archive\Application\DTOs\UpdateFolderDTO;
use App\Modules\Archive\Presentation\API\Requests\ListFoldersRequest;
use App\Modules\Archive\Presentation\API\Requests\MoveFolderRequest;
use App\Modules\Archive\Presentation\API\Requests\SoftDeleteFoldersRequest;
use App\Modules\Archive\Presentation\API\Requests\StoreFolderRequest;
use App\Modules\Archive\Presentation\API\Requests\UpdateFolderRequest;
use App\Modules\Archive\Presentation\API\Resources\FolderResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FolderController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly CreateFolderAction $createFolderAction,
        private readonly ListFoldersAction $listFoldersAction,
        private readonly GetFolderDetailsAction $getFolderDetailsAction,
        private readonly UpdateFolderAction $updateFolderAction,
        private readonly MoveFolderAction $moveFolderAction,
        private readonly SoftDeleteFoldersAction $softDeleteFoldersAction,
    ) {}

    public function index(ListFoldersRequest $request): JsonResponse
    {
        $filter = FolderFilterDTO::fromArray($request->validated());
        /** @var User|null $actor */
        $actor = $request->user();
        $result = $this->listFoldersAction->execute($filter, $actor);

        return $this->paginated(
            paginator: $result['paginator'],
            resourceClass: FolderResource::class,
            message: 'تم جلب مجلدات الأرشيف بنجاح.',
            extraMeta: [
                'root_folder' => [
                    'id' => $result['rootFolder']->id,
                    'name' => $result['rootFolder']->name,
                ],
            ]
        );
    }

    public function store(StoreFolderRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        $dto = CreateFolderDTO::fromArray($request->validated());
        $folder = $this->createFolderAction->execute($dto, $actor);

        return $this->success(
            data: new FolderResource($folder),
            message: 'تم إنشاء مجلد الأرشيف بنجاح.',
            statusCode: 201
        );
    }

    public function show(int $folder, Request $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $result = $this->getFolderDetailsAction->execute($folder, $actor);

        return $this->success(
            data: new FolderResource($result->folder),
            message: 'تم جلب تفاصيل ومحتويات المجلد بنجاح.',
            statusCode: 200
        );
    }

    public function update(int $folder, UpdateFolderRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        $dto = new UpdateFolderDTO(
            folderId: $folder,
            name: (string) $request->validated('name'),
        );

        $updatedFolder = $this->updateFolderAction->execute($dto, $actor);

        return $this->success(
            data: new FolderResource($updatedFolder),
            message: 'تم تحديث المجلد بنجاح.',
            statusCode: 200
        );
    }

    public function move(int $folder, MoveFolderRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        $rawTarget = $request->validated('target_parent_id');
        $dto = new MoveFolderDTO(
            folderId: $folder,
            targetParentId: $rawTarget !== null ? (int) $rawTarget : null,
        );

        $movedFolder = $this->moveFolderAction->execute($dto, $actor);

        return $this->success(
            data: new FolderResource($movedFolder),
            message: 'تم نقل المجلد بنجاح.',
            statusCode: 200
        );
    }

    public function destroy(SoftDeleteFoldersRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        /** @var list<int> $folderIds */
        $folderIds = array_map('intval', (array) $request->validated('folder_ids'));

        $result = $this->softDeleteFoldersAction->execute(
            new SoftDeleteFoldersDTO(
                folderIds: $folderIds,
                confirm: $request->boolean('confirm'),
            ),
            $actor,
        );

        return $this->success(
            data: $result,
            message: $result['deleted_folders_count'] === 1
                ? 'تم نقل المجلد إلى سلة المحذوفات بنجاح.'
                : 'تم نقل المجلدات إلى سلة المحذوفات بنجاح.',
            statusCode: 200
        );
    }
}
