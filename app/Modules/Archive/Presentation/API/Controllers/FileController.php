<?php

namespace App\Modules\Archive\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Archive\Application\Actions\ConfirmPresignedUploadsAction;
use App\Modules\Archive\Application\Actions\GeneratePresignedUploadUrlsAction;
use App\Modules\Archive\Application\Actions\GetFileDetailsAction;
use App\Modules\Archive\Application\Actions\ListFilesAction;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Archive\Presentation\API\Requests\ConfirmUploadFilesRequest;
use App\Modules\Archive\Presentation\API\Requests\ListFilesRequest;
use App\Modules\Archive\Presentation\API\Requests\PresignUploadFilesRequest;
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
}
