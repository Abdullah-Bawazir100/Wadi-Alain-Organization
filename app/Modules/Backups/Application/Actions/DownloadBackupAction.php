<?php

namespace App\Modules\Backups\Application\Actions;

use App\Models\User;
use App\Modules\Backups\Application\Services\BackupRetentionService;
use App\Modules\Backups\Domain\Exceptions\BackupNotFoundException;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadBackupAction
{
    public function __construct(
        private readonly BackupRetentionService $retentionService,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    /**
     * @throws BackupNotFoundException
     */
    public function execute(string $name, ?User $actor = null): StreamedResponse
    {
        $disk = (string) config('backup.disk', 'backups_local');
        $path = $this->retentionService->findBackupPathByName($name, $disk);

        if ($path === null) {
            throw new BackupNotFoundException('النسخة الاحتياطية المطلوبة لم تعد موجودة.');
        }

        // The archive holds all users' data, so every download is recorded
        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'backups',
            event: ActivityEvent::BACKUP_DOWNLOADED->value,
            description: 'تم تنزيل النسخة الاحتياطية ('.basename($path).').',
            causer: $actor,
            properties: ['disk' => $disk, 'name' => basename($path)],
        ));

        return Storage::disk($disk)->download($path, basename($path), [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
