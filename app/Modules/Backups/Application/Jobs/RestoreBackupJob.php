<?php

namespace App\Modules\Backups\Application\Jobs;

use App\Models\User;
use App\Modules\Backups\Domain\Contracts\BackupArchiveVerifierInterface;
use App\Modules\Backups\Domain\Contracts\DatabaseRestorerInterface;
use App\Modules\Backups\Domain\Exceptions\BackupCorruptedException;
use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Throwable;
use ZipArchive;

class RestoreBackupJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly string $disk,
        public readonly string $backupPath,
        public readonly ?int $actorId = null,
    ) {}

    public function handle(
        BackupArchiveVerifierInterface $archiveVerifier,
        DatabaseRestorerInterface $databaseRestorer,
        ActivityLoggerInterface $activityLogger,
        ResponseCacheInvalidatorInterface $cacheInvalidator,
    ): void {
        $lockKey = (string) config('backup.lock_key', 'system-backup:operation');
        $lockSeconds = max(60, (int) config('backup.lock_seconds', 900));
        $lock = Cache::lock($lockKey, $lockSeconds);

        if (! $lock->get()) {
            Log::warning('Skipped restore job because another backup/restore operation is running.');

            return;
        }

        $actor = $this->actorId !== null ? User::query()->find($this->actorId) : null;
        $workDir = rtrim((string) config('backup.temp_directory', storage_path('app/backup-temp')), '/\\')
            .DIRECTORY_SEPARATOR.'restore-'.Str::uuid()->toString();
        $enteredMaintenance = false;

        try {
            // Verify archive integrity BEFORE touching the live database
            $archiveVerifier->verify($this->disk, $this->backupPath);

            File::ensureDirectoryExists($workDir);
            $localZipPath = $this->resolveLocalZipPath($workDir);
            $extractDir = $workDir.DIRECTORY_SEPARATOR.'extracted';
            File::ensureDirectoryExists($extractDir);

            $this->extractArchive($localZipPath, $extractDir);
            $sqlDumpPath = $this->locateSqlDump($extractDir);

            Artisan::call('down');
            $enteredMaintenance = true;

            $databaseRestorer->restore($sqlDumpPath);
            $this->restoreUserFilesIfPresent($extractDir);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $cacheInvalidator->clear();
            Artisan::call('cache:clear');

            $activityLogger->record(new RecordActivityDTO(
                logName: 'backups',
                event: ActivityEvent::BACKUP_RESTORED->value,
                description: 'تمت استعادة النسخة الاحتياطية لقاعدة البيانات وملفات المستخدمين بنجاح.',
                causer: $actor,
                properties: [
                    'disk' => $this->disk,
                ],
            ));
        } catch (Throwable $exception) {
            Log::error('Backup restore job failed.', [
                'disk' => $this->disk,
                'error' => $exception->getMessage(),
            ]);

            try {
                $activityLogger->record(new RecordActivityDTO(
                    logName: 'backups',
                    event: ActivityEvent::BACKUP_RESTORE_FAILED->value,
                    description: 'فشلت عملية استعادة النسخة الاحتياطية.',
                    causer: $actor,
                    properties: [
                        'disk' => $this->disk,
                    ],
                ));
            } catch (Throwable) {
                // Never mask the primary restore failure
            }

            throw $exception;
        } finally {
            if ($enteredMaintenance) {
                try {
                    Artisan::call('up');
                } catch (Throwable) {
                }
            }

            if (is_dir($workDir)) {
                File::deleteDirectory($workDir);
            }

            $lock->release();
        }
    }

    private function resolveLocalZipPath(string $workDir): string
    {
        $driver = (string) config("filesystems.disks.{$this->disk}.driver", '');
        $filesystem = Storage::disk($this->disk);

        if ($driver === 'local') {
            return $filesystem->path($this->backupPath);
        }

        $targetZip = $workDir.DIRECTORY_SEPARATOR.'archive.zip';
        $readStream = $filesystem->readStream($this->backupPath);

        if (! is_resource($readStream)) {
            throw new BackupFailedException('تعذّر تحميل ملف النسخة الاحتياطية من التخزين السحابي.');
        }

        $writeStream = fopen($targetZip, 'wb');

        if (! is_resource($writeStream)) {
            fclose($readStream);
            throw new BackupFailedException('تعذّر إنشاء الملف المؤقت للاستعادة.');
        }

        try {
            stream_copy_to_stream($readStream, $writeStream);
        } finally {
            fclose($readStream);
            fclose($writeStream);
        }

        return $targetZip;
    }

    private function extractArchive(string $zipPath, string $extractDir): void
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw new BackupCorruptedException('تعذّر فتح ملف النسخة الاحتياطية (ZIP).');
        }

        $password = (string) config('backup.backup.password', '');

        if ($password !== '') {
            $zip->setPassword($password);
        }

        // Guard against Zip Slip (path traversal entries)
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);

            if (! is_string($entryName) || str_contains($entryName, '..') || str_starts_with($entryName, '/') || str_starts_with($entryName, '\\')) {
                $zip->close();
                throw new BackupCorruptedException('يحتوي ملف النسخة الاحتياطية على مسارات غير آمنة.');
            }
        }

        $extracted = $zip->extractTo($extractDir);
        $zip->close();

        if (! $extracted) {
            throw new BackupCorruptedException('تعذّر فك تشفير أو استخراج ملف النسخة الاحتياطية (تحقق من كلمة المرور BACKUP_ARCHIVE_PASSWORD).');
        }
    }

    private function locateSqlDump(string $extractDir): string
    {
        $dumpDir = $extractDir.DIRECTORY_SEPARATOR.'db-dumps';

        if (! is_dir($dumpDir)) {
            throw new BackupCorruptedException('لا يوجد مجلد db-dumps داخل النسخة الاحتياطية.');
        }

        $sqlFiles = glob($dumpDir.DIRECTORY_SEPARATOR.'*.sql') ?: [];

        if ($sqlFiles === [] || ! is_file($sqlFiles[0]) || filesize($sqlFiles[0]) === 0) {
            throw new BackupCorruptedException('لا يوجد ملف SQL صالح داخل النسخة الاحتياطية.');
        }

        return $sqlFiles[0];
    }

    private function restoreUserFilesIfPresent(string $extractDir): void
    {
        $extractedUsersDir = $extractDir.DIRECTORY_SEPARATOR.'users';

        if (! is_dir($extractedUsersDir)) {
            return;
        }

        $targetUsersDir = storage_path('app/private/users');
        File::ensureDirectoryExists($targetUsersDir);
        File::copyDirectory($extractedUsersDir, $targetUsersDir);
    }
}
