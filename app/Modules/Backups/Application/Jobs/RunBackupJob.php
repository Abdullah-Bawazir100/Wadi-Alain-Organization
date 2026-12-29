<?php

namespace App\Modules\Backups\Application\Jobs;

use App\Models\User;
use App\Modules\Backups\Application\Services\BackupRetentionService;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class RunBackupJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly string $trigger = 'manual',
        public readonly ?int $actorId = null,
        public readonly bool $force = false,
    ) {}

    public function handle(
        BackupRetentionService $retentionService,
        ActivityLoggerInterface $activityLogger,
    ): void {
        $lockKey = (string) config('backup.lock_key', 'system-backup:operation');
        $lockSeconds = max(60, (int) config('backup.lock_seconds', 900));
        $lock = Cache::lock($lockKey, $lockSeconds);

        if (! $lock->get()) {
            Log::warning('Skipped backup job because another backup/restore operation is already running.', [
                'trigger' => $this->trigger,
            ]);

            return;
        }

        $actor = $this->actorId !== null ? User::query()->find($this->actorId) : null;

        try {
            if ($this->trigger === 'scheduled' && ! $this->force) {
                $inspection = $retentionService->inspectChanges();

                if ($inspection['unchanged']) {
                    $activityLogger->record(new RecordActivityDTO(
                        logName: 'backups',
                        event: ActivityEvent::BACKUP_SKIPPED_UNCHANGED->value,
                        description: 'تم تخطي النسخة الاحتياطية التلقائية لعدم وجود تغييرات جديدة منذ آخر نسخة محفوظة.',
                        causer: $actor,
                        properties: [
                            'trigger' => $this->trigger,
                            'last_backup_at' => $inspection['last_backup_at'],
                        ],
                    ));

                    return;
                }
            }

            $result = $retentionService->runWithAtomicRetention();

            $activityLogger->record(new RecordActivityDTO(
                logName: 'backups',
                event: ActivityEvent::BACKUP_COMPLETED->value,
                description: $this->trigger === 'scheduled'
                    ? 'اكتملت النسخة الاحتياطية التلقائية وتم حذف النسخة القديمة بأمان.'
                    : 'اكتملت النسخة الاحتياطية اليدوية وتم حذف النسخة القديمة بأمان.',
                causer: $actor,
                properties: [
                    'trigger' => $this->trigger,
                    'disk' => $result['disk'],
                    'size_bytes' => $result['size_bytes'],
                    'deleted_old_count' => $result['deleted_old_count'],
                ],
            ));
        } catch (Throwable $exception) {
            Log::error('Backup job failed; previous backup was preserved.', [
                'trigger' => $this->trigger,
                'error' => $exception->getMessage(),
            ]);

            $activityLogger->record(new RecordActivityDTO(
                logName: 'backups',
                event: ActivityEvent::BACKUP_FAILED->value,
                description: 'فشل إنشاء النسخة الاحتياطية وتم الاحتفاظ بالنسخة القديمة دون حذف.',
                causer: $actor,
                properties: [
                    'trigger' => $this->trigger,
                ],
            ));

            throw $exception;
        } finally {
            $lock->release();
        }
    }
}
