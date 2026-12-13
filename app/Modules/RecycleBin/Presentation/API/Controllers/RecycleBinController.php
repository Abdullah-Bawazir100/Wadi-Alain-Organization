<?php

namespace App\Modules\RecycleBin\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Archive\Presentation\API\Resources\FileResource;
use App\Modules\Archive\Presentation\API\Resources\FolderResource;
use App\Modules\RecycleBin\Application\Actions\EmptyRecycleBinAction;
use App\Modules\RecycleBin\Application\Actions\ForceDeleteFilesAction;
use App\Modules\RecycleBin\Application\Actions\ForceDeleteFoldersAction;
use App\Modules\RecycleBin\Application\Actions\GetTrashedFolderDetailsAction;
use App\Modules\RecycleBin\Application\Actions\ListTrashedItemsAction;
use App\Modules\RecycleBin\Application\Actions\RestoreFilesAction;
use App\Modules\RecycleBin\Application\Actions\RestoreFoldersAction;
use App\Modules\RecycleBin\Application\DTOs\ForceDeleteItemsDTO;
use App\Modules\RecycleBin\Application\DTOs\RecycleBinFilterDTO;
use App\Modules\RecycleBin\Application\DTOs\RestoreFilesDTO;
use App\Modules\RecycleBin\Application\DTOs\RestoreFoldersDTO;
use App\Modules\RecycleBin\Presentation\API\Requests\ForceDeleteFilesRequest;
use App\Modules\RecycleBin\Presentation\API\Requests\ForceDeleteFoldersRequest;
use App\Modules\RecycleBin\Presentation\API\Requests\ListRecycleBinRequest;
use App\Modules\RecycleBin\Presentation\API\Requests\RestoreFilesRequest;
use App\Modules\RecycleBin\Presentation\API\Requests\RestoreFoldersRequest;
use App\Modules\RecycleBin\Presentation\API\Resources\TrashedFolderResource;
use App\Modules\RecycleBin\Presentation\API\Resources\TrashedItemResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecycleBinController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly ListTrashedItemsAction $listTrashedItemsAction,
        private readonly GetTrashedFolderDetailsAction $getTrashedFolderDetailsAction,
        private readonly RestoreFoldersAction $restoreFoldersAction,
        private readonly RestoreFilesAction $restoreFilesAction,
        private readonly ForceDeleteFoldersAction $forceDeleteFoldersAction,
        private readonly ForceDeleteFilesAction $forceDeleteFilesAction,
        private readonly EmptyRecycleBinAction $emptyRecycleBinAction,
    ) {}

    public function index(ListRecycleBinRequest $request): JsonResponse
    {
        $filter = RecycleBinFilterDTO::fromArray($request->validated());
        /** @var User|null $actor */
        $actor = $request->user();
        $paginator = $this->listTrashedItemsAction->execute($filter, $actor);

        return $this->paginated(
            paginator: $paginator,
            resourceClass: TrashedItemResource::class,
            message: 'تم جلب محتويات سلة المحذوفات بنجاح.',
        );
    }

    public function showFolder(int $folder, Request $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $trashedFolder = $this->getTrashedFolderDetailsAction->execute($folder, $actor);

        return $this->success(
            data: new TrashedFolderResource($trashedFolder),
            message: 'تم جلب تفاصيل المجلد المحذوف بنجاح.',
            statusCode: 200,
        );
    }

    public function restoreFolders(RestoreFoldersRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        /** @var list<int> $folderIds */
        $folderIds = array_map('intval', $request->validated('folder_ids'));
        $dto = new RestoreFoldersDTO(
            folderIds: $folderIds,
            includeContents: $request->boolean('include_contents', true),
            onConflict: (string) ($request->validated('on_conflict') ?? RestoreFoldersDTO::CONFLICT_FAIL),
        );

        $result = $this->restoreFoldersAction->execute($dto, $actor);

        return $this->success(
            data: [
                'restored_count' => $result['restored_count'],
                'include_contents' => $result['include_contents'],
                'folders' => FolderResource::collection($result['folders']),
            ],
            message: $result['restored_count'] === 1
                ? 'تمت استعادة المجلد بنجاح.'
                : 'تمت استعادة المجلدات المحددة بنجاح.',
            statusCode: 200,
        );
    }

    public function restoreFiles(RestoreFilesRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        /** @var list<int> $fileIds */
        $fileIds = array_map('intval', $request->validated('file_ids'));
        $dto = new RestoreFilesDTO(
            fileIds: $fileIds,
            onConflict: (string) ($request->validated('on_conflict') ?? RestoreFilesDTO::CONFLICT_FAIL),
        );

        $result = $this->restoreFilesAction->execute($dto, $actor);

        return $this->success(
            data: [
                'restored_count' => $result['restored_count'],
                'files' => FileResource::collection($result['files']),
            ],
            message: $result['restored_count'] === 1
                ? 'تمت استعادة الملف بنجاح.'
                : 'تمت استعادة الملفات المحددة بنجاح.',
            statusCode: 200,
        );
    }

    public function forceDeleteFolders(ForceDeleteFoldersRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        /** @var list<int> $folderIds */
        $folderIds = array_map('intval', $request->validated('folder_ids'));
        $result = $this->forceDeleteFoldersAction->execute(new ForceDeleteItemsDTO($folderIds), $actor);

        return $this->success(
            data: $result,
            message: $result['deleted_folders_count'] === 1
                ? 'تم الحذف النهائي للمجلد ومحتوياته وتفريغ مساحته من AWS S3 بنجاح.'
                : 'تم الحذف النهائي للمجلدات المحددة وتفريغ مساحتها من AWS S3 بنجاح.',
            statusCode: 200,
        );
    }

    public function forceDeleteFiles(ForceDeleteFilesRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        /** @var list<int> $fileIds */
        $fileIds = array_map('intval', $request->validated('file_ids'));
        $result = $this->forceDeleteFilesAction->execute(new ForceDeleteItemsDTO($fileIds), $actor);

        return $this->success(
            data: $result,
            message: $result['deleted_count'] === 1
                ? 'تم الحذف النهائي للملف وتفريغ مساحته من AWS S3 بنجاح.'
                : 'تم الحذف النهائي للملفات المحددة وتفريغ مساحتها من AWS S3 بنجاح.',
            statusCode: 200,
        );
    }

    public function empty(Request $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $result = $this->emptyRecycleBinAction->execute($actor);

        return $this->success(
            data: $result,
            message: 'تم تفريغ سلة المحذوفات وتفريغ المساحة من AWS S3 بنجاح.',
            statusCode: 200,
        );
    }
}
