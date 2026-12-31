<?php

namespace App\Modules\Backups\Infrastructure\Services;

use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use Illuminate\Database\ConfigurationUrlParser;
use PDO;

/**
 * Opens a dedicated MySQL/MariaDB connection for dumping and restoring, so session
 * settings and unbuffered reads never leak into the application's own connection.
 */
class PdoBackupConnection
{
    public static function open(): PDO
    {
        $name = (string) config('database.default', 'mysql');
        $config = config("database.connections.{$name}");

        if (! is_array($config)) {
            throw new BackupFailedException('إعدادات الاتصال بقاعدة البيانات غير صالحة للنسخ الاحتياطي.');
        }

        $config = (new ConfigurationUrlParser)->parseConfiguration($config);
        $driver = strtolower((string) ($config['driver'] ?? ''));

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new BackupFailedException("النسخ والاستعادة غير مدعومين لنوع الاتصال الحالي ({$driver}).");
        }

        $pdo = app('db.factory')->make($config, 'backup-operation')->getPdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // Keep exact textual values (decimals, big integers) instead of PHP floats/ints
        $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
        // Same session settings while dumping and restoring, as mysqldump does
        $pdo->exec("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO', time_zone = '+00:00'");

        return $pdo;
    }

    /**
     * Web requests are often limited to 30 seconds on shared hosting. CLI and queue
     * workers have no limit (0), which must stay untouched.
     */
    public static function extendTimeLimit(int $seconds): void
    {
        if ((int) ini_get('max_execution_time') > 0 && function_exists('set_time_limit')) {
            @set_time_limit(max(60, $seconds));
        }
    }
}
