<?php

namespace App\Modules\Archive\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Archive\Application\Actions\CreateFolderAction;
use App\Modules\Archive\Application\Actions\GetFolderDetailsAction;
use App\Modules\Archive\Application\Actions\ListFoldersAction;
use App\Modules\Archive\Application\DTOs\CreateFolderDTO;
use App\Modules\Archive\Application\DTOs\FolderFilterDTO;
use App\Modules\Archive\Presentation\API\Requests\ListFoldersRequest;
use App\Modules\Archive\Presentation\API\Requests\StoreFolderRequest;
use App\Modules\Archive\Presentation\API\Resources\FolderResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class FolderController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly CreateFolderAction $createFolderAction,
        private readonly ListFoldersAction $listFoldersAction,
        private readonly GetFolderDetailsAction $getFolderDetailsAction,
    ) {}

    public function index(ListFoldersRequest $request): JsonResponse
    {
        $filter = FolderFilterDTO::fromArray($request->validated());
        $result = $this->listFoldersAction->execute($filter);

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

    public function show(int $folder): JsonResponse
    {
        $result = $this->getFolderDetailsAction->execute($folder);

        return $this->success(
            data: new FolderResource($result->folder),
            message: 'تم جلب تفاصيل ومحتويات المجلد بنجاح.',
            statusCode: 200
        );
    }
}
