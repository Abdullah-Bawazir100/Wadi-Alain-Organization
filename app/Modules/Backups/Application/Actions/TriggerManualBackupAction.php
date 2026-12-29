<?php

namespace App\Modules\Backups\Application\Actions;

use App\Models\User;
use App\Modules\Backups\Application\Jobs\RunBackupJob;
use App\Modules\Backups\Application\Services\BackupRetentionService;
use App\Modules\Backups\Domain\Exceptions\BackupInProgressException;
use App\Modules\Backups\Domain\Exceptions\BackupUnchangedException;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Illuminate\Support\Facades\Cache;

class TriggerManualBackupAction
{
    public function __construct(
        private readonly BackupRetentionService $retentionService,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    /**
     * @return array{status: string, disk: string, queue: string}
     *
     * @throws BackupInProgressException
     * @throws BackupUnchangedException
     */
    public function execute(?User $actor = null, bool $confirm = false): array
    {
        $lockKey = (string) config('backup.lock_key', 'system-backup:operation');
        $probeLock = Cache::lock($lockKey, 10);

        if (! $probeLock->get()) {
            throw new BackupInProgressException;
        }

        $probeLock->release();

        $queueName = (string) config('backup.queue', 'backups');
        $disk = (string) config('backup.disk', 'backups_local');

        if (! $confirm) {
            $inspection = $this->retentionService->inspectChanges($disk);

            if ($inspection['unchanged']) {
                throw new BackupUnchangedException($inspection['last_backup_at']);
            }
        }

        RunBackupJob::dispatch(trigger: 'manual', actorId: $actor?->id, force: $confirm)
            ->onQueue($queueName);

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'backups',
            event: ActivityEvent::BACKUP_REQUESTED->value,
            description: 'تم طلب إنشاء نسخة احتياطية يدوية وإضافتها إلى طابور المعالجة.',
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
