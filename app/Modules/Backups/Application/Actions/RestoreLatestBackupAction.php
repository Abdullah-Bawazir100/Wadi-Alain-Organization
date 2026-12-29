<?php

namespace App\Modules\Backups\Application\Actions;

use App\Models\User;
use App\Modules\Backups\Application\Jobs\RestoreBackupJob;
use App\Modules\Backups\Application\Services\BackupRetentionService;
use App\Modules\Backups\Domain\Exceptions\BackupInProgressException;
use App\Modules\Backups\Domain\Exceptions\BackupNotFoundException;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Illuminate\Support\Facades\Cache;

class RestoreLatestBackupAction
{
    public function __construct(
        private readonly BackupRetentionService $retentionService,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    /**
     * @return array{status: string, disk: string, queue: string}
     *
     * @throws BackupInProgressException
     * @throws BackupNotFoundException
     */
    public function execute(?User $actor = null): array
    {
        $lockKey = (string) config('backup.lock_key', 'system-backup:operation');
        $probeLock = Cache::lock($lockKey, 10);

        if (! $probeLock->get()) {
            throw new BackupInProgressException;
        }

        $probeLock->release();

        $disk = (string) config('backup.disk', 'backups_local');
        $latestPath = $this->retentionService->findLatestBackupPath($disk);

        if ($latestPath === null) {
            throw new BackupNotFoundException;
        }

        $queueName = (string) config('backup.queue', 'backups');

        RestoreBackupJob::dispatch(disk: $disk, backupPath: $latestPath, actorId: $actor?->id)
            ->onQueue($queueName);

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'backups',
            event: ActivityEvent::BACKUP_RESTORE_REQUESTED->value,
            description: 'تم طلب استعادة أحدث نسخة احتياطية وإضافتها إلى طابور المعالجة.',
            causer: $actor,
            properties: [
                'disk' => $disk,
                'queue' => $queueName,
            ],
        ));

        return [
            'status' => 'queued',
            'disk' => $disk,
            'queue' => $queueName,
        ];
    }
}
