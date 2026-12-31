<?php

namespace App\Modules\Backups\Infrastructure\Services;

use App\Modules\Backups\Domain\Contracts\DatabaseRestorerInterface;
use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Restores a SQL dump through PDO, for hosts that forbid PHP from starting external
 * programs. DROP/CREATE TABLE cannot be rolled back by MySQL, so the current data is
 * dumped first and put back if the restore fails half-way.
 */
class PdoDatabaseRestorer implements DatabaseRestorerInterface
{
    public function __construct(
        private readonly SqlDumpReader $reader = new SqlDumpReader,
    ) {}

    public function restore(string $sqlFilePath): void
    {
        if (! is_file($sqlFilePath) || ! is_readable($sqlFilePath) || filesize($sqlFilePath) === 0) {
            throw new BackupFailedException('ملف قاعدة البيانات المطلوب استعادته غير موجود أو فارغ.');
        }

        // Closing the browser must not stop a restore half-way
        ignore_user_abort(true);
        PdoBackupConnection::extendTimeLimit((int) config('backup.restore_timeout_seconds', 600));

        $this->reader->assertComplete($sqlFilePath);
        $safetyDump = $this->dumpCurrentData();

        try {
            $this->import($sqlFilePath);
        } catch (Throwable $exception) {
            Log::error('Database PDO restore failed; putting the previous data back.', [
                'error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);

            $this->putPreviousDataBack($safetyDump);

            throw new BackupFailedException('تعذّرت استعادة النسخة الاحتياطية، وأُعيدت البيانات السابقة كما كانت.');
        }

        @unlink($safetyDump);
    }

    private function dumpCurrentData(): string
    {
        $directory = rtrim((string) config('backup.temp_directory', storage_path('app/backup-temp')), '/\\');
        File::ensureDirectoryExists($directory);
        $path = $directory.DIRECTORY_SEPARATOR.'before-restore-'.Str::uuid()->toString().'.sql';

        $connection = (string) config('database.default', 'mysql');

        try {
            (new PdoMySqlDumper)
                ->setTimeout((int) config('backup.restore_timeout_seconds', 600))
                ->excludeTables((array) config("database.connections.{$connection}.dump.exclude_tables", []))
                ->dumpToFile($path);
        } catch (Throwable $exception) {
            Log::error('Could not save the current data before the restore; nothing was changed.', [
                'error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);

            throw new BackupFailedException('تعذّر حفظ البيانات الحالية قبل الاستعادة، ولم يتغير شيء.');
        }

        return $path;
    }

    private function putPreviousDataBack(string $safetyDump): void
    {
        try {
            $this->import($safetyDump);
        } catch (Throwable $exception) {
            // The file is kept on purpose: it is the only copy of the data before the restore
            Log::critical('Could not put the previous data back. Import this file manually.', [
                'file' => $safetyDump,
                'error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);

            throw new BackupFailedException('تعذّرت الاستعادة وتعذّرت إعادة البيانات السابقة. الملف محفوظ على الخادم ومساره في سجل الأخطاء.');
        }

        @unlink($safetyDump);
    }

    private function import(string $path): void
    {
        $pdo = PdoBackupConnection::open();
        // Fail (and put the data back) rather than hang when a table stays locked
        $pdo->exec('SET SESSION lock_wait_timeout = 30');
        $pdo->exec('SET SESSION foreign_key_checks = 0');

        foreach ($this->reader->statements($path) as $statement) {
            $pdo->exec($statement);
        }
    }
}
