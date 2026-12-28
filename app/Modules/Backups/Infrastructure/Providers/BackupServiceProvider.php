<?php

namespace App\Modules\Backups\Infrastructure\Providers;

use App\Modules\Backups\Domain\Contracts\BackupArchiveVerifierInterface;
use App\Modules\Backups\Domain\Contracts\BackupFingerprintCalculatorInterface;
use App\Modules\Backups\Domain\Contracts\BackupRunnerInterface;
use App\Modules\Backups\Domain\Contracts\DatabaseRestorerInterface;
use App\Modules\Backups\Infrastructure\Services\DatabaseAndFilesFingerprintCalculator;
use App\Modules\Backups\Infrastructure\Services\MysqlCliDatabaseRestorer;
use App\Modules\Backups\Infrastructure\Services\SpatieBackupRunner;
use App\Modules\Backups\Infrastructure\Services\ZipBackupArchiveVerifier;
use Illuminate\Support\ServiceProvider;

class BackupServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BackupRunnerInterface::class, SpatieBackupRunner::class);
        $this->app->bind(BackupArchiveVerifierInterface::class, ZipBackupArchiveVerifier::class);
        $this->app->bind(DatabaseRestorerInterface::class, MysqlCliDatabaseRestorer::class);
        $this->app->bind(BackupFingerprintCalculatorInterface::class, DatabaseAndFilesFingerprintCalculator::class);
    }
}
