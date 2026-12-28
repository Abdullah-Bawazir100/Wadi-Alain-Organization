<?php

namespace App\Modules\Backups\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Backups\Application\Actions\RestoreLatestBackupAction;
use App\Modules\Backups\Application\Actions\TriggerManualBackupAction;
use App\Modules\Backups\Presentation\API\Requests\CreateBackupRequest;
use App\Modules\Backups\Presentation\API\Requests\RestoreBackupRequest;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class BackupController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly TriggerManualBackupAction $triggerManualBackupAction,
        private readonly RestoreLatestBackupAction $restoreLatestBackupAction,
    ) {}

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
        $result = $this->restoreLatestBackupAction->execute($request->user());

        return $this->success(
            data: $result,
            message: 'تم إرسال طلب استعادة النسخة الاحتياطية بنجاح وسيتم تنفيذها في الخلفية.',
            statusCode: 202,
        );
    }
}
