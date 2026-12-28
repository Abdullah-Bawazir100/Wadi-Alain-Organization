<?php

namespace App\Modules\Backups\Infrastructure\Services;

use App\Modules\Backups\Domain\Contracts\BackupRunnerInterface;
use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

class SpatieBackupRunner implements BackupRunnerInterface
{
    public function run(string $disk): void
    {
        try {
            $exitCode = Artisan::call('backup:run', [
                '--only-to-disk' => $disk,
                '--disable-notifications' => true,
            ]);
        } catch (Throwable $exception) {
            Log::error('Spatie backup command threw an exception.', [
                'disk' => $disk,
                'error' => $exception->getMessage(),
            ]);

            throw new BackupFailedException;
        }

        if ($exitCode !== 0) {
            Log::error('Spatie backup command returned a non-zero exit code.', [
                'disk' => $disk,
                'exit_code' => $exitCode,
                'output' => Artisan::output(),
            ]);

            throw new BackupFailedException;
        }
    }
}
