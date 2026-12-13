<?php

namespace App\Modules\Archive\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Archive\Application\Actions\ConfirmPresignedUploadsAction;
use App\Modules\Archive\Application\Actions\GeneratePresignedUploadUrlsAction;
use App\Modules\Archive\Application\Actions\GetFileDetailsAction;
use App\Modules\Archive\Application\Actions\ListFilesAction;
use App\Modules\Archive\Application\Actions\MoveFilesAction;
use App\Modules\Archive\Application\Actions\SoftDeleteFilesAction;
use App\Modules\Archive\Application\Actions\UpdateFileAction;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Archive\Application\DTOs\MoveFilesDTO;
use App\Modules\Archive\Application\DTOs\SoftDeleteFilesDTO;
use App\Modules\Archive\Application\DTOs\UpdateFileDTO;
use App\Modules\Archive\Presentation\API\Requests\ConfirmUploadFilesRequest;
use App\Modules\Archive\Presentation\API\Requests\ListFilesRequest;
use App\Modules\Archive\Presentation\API\Requests\MoveFilesRequest;
use App\Modules\Archive\Presentation\API\Requests\PresignUploadFilesRequest;
use App\Modules\Archive\Presentation\API\Requests\SoftDeleteFilesRequest;
use App\Modules\Archive\Presentation\API\Requests\UpdateFileRequest;
use App\Modules\Archive\Presentation\API\Resources\FileResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FileController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GeneratePresignedUploadUrlsAction $generatePresignedUploadUrlsAction,
        private readonly ConfirmPresignedUploadsAction $confirmPresignedUploadsAction,
        private readonly ListFilesAction $listFilesAction,
        private readonly GetFileDetailsAction $getFileDetailsAction,
        private readonly UpdateFileAction $updateFileAction,
        private readonly MoveFilesAction $moveFilesAction,
        private readonly SoftDeleteFilesAction $softDeleteFilesAction,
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

    public function presign(PresignUploadFilesRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        $presigned = $this->generatePresignedUploadUrlsAction->execute($request->toDTO(), $actor);
        $count = count($presigned['files']);

        return $this->success(
            data: $presigned,
            message: $count === 1
                ? 'تم إنشاء رابط الرفع المؤقت بنجاح.'
                : 'تم إنشاء روابط الرفع المؤقتة بنجاح.',
            statusCode: 200
        );
    }

    public function confirm(ConfirmUploadFilesRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        $files = $this->confirmPresignedUploadsAction->execute($request->toDTO(), $actor);

        return $this->success(
            data: [
                'uploaded_count' => $files->count(),
                'files' => FileResource::collection($files),
            ],
            message: $files->count() === 1
                ? 'تم حفظ بيانات الملف في الأرشيف بنجاح.'
                : 'تم حفظ بيانات الملفات في الأرشيف بنجاح.',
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

    public function update(int $file, UpdateFileRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        $updatedFile = $this->updateFileAction->execute(
            new UpdateFileDTO(
                fileId: $file,
                originalName: (string) $request->validated('original_name'),
            ),
            $actor,
        );

        return $this->success(
            data: new FileResource($updatedFile),
            message: 'تم تحديث الملف بنجاح.',
            statusCode: 200
        );
    }

    public function move(MoveFilesRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $rawTarget = $request->validated('target_folder_id');

        /** @var list<int> $fileIds */
        $fileIds = array_map('intval', (array) $request->validated('file_ids'));

        $movedFiles = $this->moveFilesAction->execute(
            new MoveFilesDTO(
                fileIds: $fileIds,
                targetFolderId: $rawTarget !== null ? (int) $rawTarget : null,
            ),
            $actor,
        );

        return $this->success(
            data: [
                'moved_count' => $movedFiles->count(),
                'files' => FileResource::collection($movedFiles),
            ],
            message: $movedFiles->count() === 1
                ? 'تم نقل الملف بنجاح.'
                : 'تم نقل الملفات بنجاح.',
            statusCode: 200
        );
    }

    public function destroy(SoftDeleteFilesRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        /** @var list<int> $fileIds */
        $fileIds = array_map('intval', (array) $request->validated('file_ids'));

        $result = $this->softDeleteFilesAction->execute(
            new SoftDeleteFilesDTO($fileIds),
            $actor,
        );

        return $this->success(
            data: $result,
            message: $result['deleted_count'] === 1
                ? 'تم نقل الملف إلى سلة المحذوفات بنجاح.'
                : 'تم نقل الملفات إلى سلة المحذوفات بنجاح.',
            statusCode: 200
        );
    }
}
