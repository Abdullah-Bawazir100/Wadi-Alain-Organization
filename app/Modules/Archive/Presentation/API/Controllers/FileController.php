<?php

namespace App\Modules\Archive\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Archive\Application\Actions\GetFileDetailsAction;
use App\Modules\Archive\Application\Actions\ListFilesAction;
use App\Modules\Archive\Application\Actions\UploadFilesAction;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Archive\Application\DTOs\UploadArchiveFilesDTO;
use App\Modules\Archive\Presentation\API\Requests\ListFilesRequest;
use App\Modules\Archive\Presentation\API\Requests\UploadFilesRequest;
use App\Modules\Archive\Presentation\API\Resources\FileResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FileController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly UploadFilesAction $uploadFilesAction,
        private readonly ListFilesAction $listFilesAction,
        private readonly GetFileDetailsAction $getFileDetailsAction,
    ) {}

    public function index(ListFilesRequest $request): JsonResponse
    {
        $filter = FileFilterDTO::fromArray($request->validated());
        /** @var User|null $actor */
        $actor = $request->user();
        $paginator = $this->listFilesAction->execute($filter, $actor);

        return $this->paginated(
            paginator: $paginator,
            resourceClass: FileResource::class,
            message: 'تم جلب ملفات الأرشيف بنجاح.'
        );
    }

    public function store(UploadFilesRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        $dto = new UploadArchiveFilesDTO(
            folderId: (int) $request->validated('folder_id'),
            files: $request->uploadedFiles(),
        );

        $files = $this->uploadFilesAction->execute($dto, $actor);

        return $this->success(
            data: [
                'uploaded_count' => $files->count(),
                'files' => FileResource::collection($files),
            ],
            message: $files->count() === 1
                ? 'تم استلام الملف وجدولة رفعه إلى الأرشيف بنجاح.'
                : 'تم استلام الملفات وجدولة رفعها إلى الأرشيف بنجاح.',
            statusCode: 201
        );
    }

    public function show(int $file, Request $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $fileRecord = $this->getFileDetailsAction->execute($file, $actor);

        return $this->success(
            data: new FileResource($fileRecord),
            message: 'تم جلب بيانات الملف بنجاح.',
            statusCode: 200
        );
    }
}
