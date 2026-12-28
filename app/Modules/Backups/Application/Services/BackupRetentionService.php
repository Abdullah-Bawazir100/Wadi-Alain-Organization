<?php

namespace App\Modules\Backups\Application\Services;

use App\Modules\Backups\Domain\Contracts\BackupArchiveVerifierInterface;
use App\Modules\Backups\Domain\Contracts\BackupFingerprintCalculatorInterface;
use App\Modules\Backups\Domain\Contracts\BackupRunnerInterface;
use App\Modules\Backups\Domain\Exceptions\BackupCorruptedException;
use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BackupRetentionService
{
    public function __construct(
        private readonly BackupRunnerInterface $backupRunner,
        private readonly BackupArchiveVerifierInterface $archiveVerifier,
        private readonly ?BackupFingerprintCalculatorInterface $fingerprintCalculator = null,
        private readonly BackupFingerprintStore $fingerprintStore = new BackupFingerprintStore,
    ) {}

    /**
     * Check whether the current database and included files match the latest verified backup.
     *
     * @return array{unchanged: bool, fingerprint: string, last_backup_at: string|null}
     */
    public function inspectChanges(?string $disk = null): array
    {
        $targetDisk = $disk ?? (string) config('backup.disk', 'backups_local');
        $currentFingerprint = $this->fingerprintCalculator?->calculate() ?? '';

        if ($currentFingerprint === '') {
            return [
                'unchanged' => false,
                'fingerprint' => '',
                'last_backup_at' => null,
            ];
        }

        $latestPath = $this->findLatestBackupPath($targetDisk);

        if ($latestPath === null) {
            return [
                'unchanged' => false,
                'fingerprint' => $currentFingerprint,
                'last_backup_at' => null,
            ];
        }

        $stored = $this->fingerprintStore->get($targetDisk);

        if ($stored === null || ! hash_equals($stored['fingerprint'], $currentFingerprint)) {
            return [
                'unchanged' => false,
                'fingerprint' => $currentFingerprint,
                'last_backup_at' => $stored['created_at'] ?? null,
            ];
        }

        return [
            'unchanged' => true,
            'fingerprint' => $currentFingerprint,
            'last_backup_at' => $stored['created_at'] ?? null,
        ];
    }

    /**
     * Execute a new backup, verify its integrity, and ONLY THEN delete previous backups
     * so at most one verified backup remains without ever risking zero backups.
     *
     * @return array{disk: string, path: string, size_bytes: int, deleted_old_count: int}
     *
     * @throws BackupFailedException
     * @throws BackupCorruptedException
     */
    public function runWithAtomicRetention(?string $disk = null): array
    {
        $targetDisk = $disk ?? (string) config('backup.disk', 'backups_local');
        $filesystem = Storage::disk($targetDisk);
        $previousBackups = $this->listBackupZipPaths($targetDisk);
        // Capture fingerprint BEFORE dumping so concurrent writes during the backup aren't mistakenly marked backed up
        $fingerprintBeforeRun = $this->fingerprintCalculator?->calculate();

        $this->backupRunner->run($targetDisk);

        $currentBackups = $this->listBackupZipPaths($targetDisk);
        $newBackups = array_values(array_diff($currentBackups, $previousBackups));

        if ($newBackups === []) {
            throw new BackupFailedException('لم يتم العثور على ملف النسخة الاحتياطية الجديدة بعد انتهاء العملية.');
        }

        // Pick newest created archive in case multiple files appeared
        usort(
            $newBackups,
            static fn (string $a, string $b): int => $filesystem->lastModified($b) <=> $filesystem->lastModified($a)
        );
        $newBackupPath = $newBackups[0];

        try {
            $this->archiveVerifier->verify($targetDisk, $newBackupPath);
        } catch (Throwable $exception) {
            // Remove ONLY the invalid new archive(s); preserve ALL previous valid backups untouched!
            foreach ($newBackups as $invalidPath) {
                $filesystem->delete($invalidPath);
            }

            throw $exception;
        }

        $deletedOldCount = 0;

        foreach ($previousBackups as $oldPath) {
            if ($oldPath !== $newBackupPath && $filesystem->exists($oldPath)) {
                $filesystem->delete($oldPath);
                $deletedOldCount++;
            }
        }

        // Also clean any unexpected extra new files besides the chosen latest one
        foreach (array_slice($newBackups, 1) as $extraNewPath) {
            if ($filesystem->exists($extraNewPath)) {
                $filesystem->delete($extraNewPath);
            }
        }

        if ($fingerprintBeforeRun !== null && $fingerprintBeforeRun !== '') {
            $this->fingerprintStore->save($targetDisk, $newBackupPath, $fingerprintBeforeRun);
        }

        return [
            'disk' => $targetDisk,
            'path' => $newBackupPath,
            'size_bytes' => (int) $filesystem->size($newBackupPath),
            'deleted_old_count' => $deletedOldCount,
        ];
    }

    public function findLatestBackupPath(?string $disk = null): ?string
    {
        $targetDisk = $disk ?? (string) config('backup.disk', 'backups_local');
        $paths = $this->listBackupZipPaths($targetDisk);

        if ($paths === []) {
            return null;
        }

        $filesystem = Storage::disk($targetDisk);

        usort(
            $paths,
            static fn (string $a, string $b): int => $filesystem->lastModified($b) <=> $filesystem->lastModified($a)
        );

        return $paths[0];
    }

    /**
     * @return list<string>
     */
    public function listBackupZipPaths(string $disk): array
    {
        $backupName = trim((string) config('backup.backup.name', 'wadi-alain-backups'), '/');
        $filesystem = Storage::disk($disk);

        if (! $filesystem->exists($backupName)) {
            return [];
        }

        return array_values(array_filter(
            $filesystem->files($backupName),
            static fn (string $path): bool => str_ends_with(strtolower($path), '.zip')
        ));
    }
}
