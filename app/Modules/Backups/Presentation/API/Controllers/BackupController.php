<?php

namespace App\Modules\Backups\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Backups\Application\Actions\DownloadBackupAction;
use App\Modules\Backups\Application\Actions\RestoreBackupAction;
use App\Modules\Backups\Application\Actions\TriggerManualBackupAction;
use App\Modules\Backups\Application\Services\BackupRetentionService;
use App\Modules\Backups\Presentation\API\Requests\CreateBackupRequest;
use App\Modules\Backups\Presentation\API\Requests\DownloadBackupRequest;
use App\Modules\Backups\Presentation\API\Requests\RestoreBackupRequest;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly TriggerManualBackupAction $triggerManualBackupAction,
        private readonly RestoreBackupAction $restoreBackupAction,
        private readonly DownloadBackupAction $downloadBackupAction,
        private readonly BackupRetentionService $retentionService,
    ) {}

    public function index(): JsonResponse
    {
        return $this->success(
            data: $this->retentionService->listBackups(),
            message: 'تم جلب النسخ الاحتياطية بنجاح.',
        );
    }

    public function download(DownloadBackupRequest $request): StreamedResponse
    {
        return $this->downloadBackupAction->execute($request->validated('name'), $request->user());
    }

    public function store(CreateBackupRequest $request): JsonResponse
    {
        $result = $this->triggerManualBackupAction->execute(
            actor: $request->user(),
            confirm: $request->boolean('confirm'),
        );

        return $this->success(
            data: $result,
            message: 'تم إرسال طلب إنشاء النسخة الاحتياطية بنجاح وسيتم تنفيذها في الخلفية.',
            statusCode: 202,
        );
    }

    public function restore(RestoreBackupRequest $request): JsonResponse
    {
        $result = $this->restoreBackupAction->execute(
            actor: $request->user(),
            name: $request->validated('name'),
        );

        return $this->success(
            data: $result,
            message: 'تم إرسال طلب استعادة النسخة الاحتياطية بنجاح وسيتم تنفيذها في الخلفية.',
            statusCode: 202,
        );
    }
}
