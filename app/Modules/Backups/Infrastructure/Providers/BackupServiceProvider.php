<?php

namespace App\Modules\Backups\Infrastructure\Providers;

use App\Modules\Backups\Domain\Contracts\BackupArchiveVerifierInterface;
use App\Modules\Backups\Domain\Contracts\BackupFingerprintCalculatorInterface;
use App\Modules\Backups\Domain\Contracts\BackupRunnerInterface;
use App\Modules\Backups\Domain\Contracts\DatabaseRestorerInterface;
use App\Modules\Backups\Infrastructure\Services\DatabaseAndFilesFingerprintCalculator;
use App\Modules\Backups\Infrastructure\Services\MysqlCliDatabaseRestorer;
use App\Modules\Backups\Infrastructure\Services\PdoDatabaseRestorer;
use App\Modules\Backups\Infrastructure\Services\PdoMySqlDumper;
use App\Modules\Backups\Infrastructure\Services\SpatieBackupRunner;
use App\Modules\Backups\Infrastructure\Services\ZipBackupArchiveVerifier;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Spatie\Backup\Tasks\Backup\DbDumperFactory;
use Spatie\DbDumper\Databases\MariaDb;
use Spatie\DbDumper\Databases\MySql;
use Spatie\DbDumper\DbDumper;

class BackupServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BackupRunnerInterface::class, SpatieBackupRunner::class);
        $this->app->bind(BackupArchiveVerifierInterface::class, ZipBackupArchiveVerifier::class);
        $this->app->bind(
            DatabaseRestorerInterface::class,
            static fn (Application $app): DatabaseRestorerInterface => $app->make(
                self::usesPdoEngine() ? PdoDatabaseRestorer::class : MysqlCliDatabaseRestorer::class
            )
        );
        $this->app->bind(BackupFingerprintCalculatorInterface::class, DatabaseAndFilesFingerprintCalculator::class);
    }

    public function boot(): void
    {
        DbDumperFactory::extend('mysql', static fn (): DbDumper => self::usesPdoEngine() ? new PdoMySqlDumper : new MySql);
        DbDumperFactory::extend('mariadb', static fn (): DbDumper => self::usesPdoEngine() ? new PdoMySqlDumper : new MariaDb);
    }

    private static function usesPdoEngine(): bool
    {
        return strtolower((string) config('backup.database_engine', 'cli')) === 'pdo';
    }
}
