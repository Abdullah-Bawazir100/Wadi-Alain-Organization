<?php

use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;

return [

    /*
    |--------------------------------------------------------------------------
    | Module Runtime Settings
    |--------------------------------------------------------------------------
    */

    'disk' => (string) env('BACKUP_DISK', 'backups_local'),

    'queue' => (string) env('BACKUP_QUEUE', 'backups'),

    'schedule_time' => (string) env('BACKUP_SCHEDULE_TIME', '02:00'),

    'schedule_timezone' => (string) env('BACKUP_SCHEDULE_TIMEZONE', 'Asia/Aden'),

    'lock_key' => 'system-backup:operation',

    'lock_seconds' => (int) env('BACKUP_LOCK_SECONDS', 900),

    'temp_directory' => storage_path('app/backup-temp'),

    // "cli" runs mysqldump/mysql. "pdo" uses the PHP database connection only, for shared
    // hosting that blocks PHP from starting external programs.
    'database_engine' => (string) env('BACKUP_DATABASE_ENGINE', 'cli'),

    'restore_binary_path' => env('MYSQL_RESTORE_BINARY_PATH', ''),

    'restore_timeout_seconds' => (int) env('BACKUP_RESTORE_TIMEOUT_SECONDS', 600),

    'restore_skip_ssl' => (bool) env('BACKUP_RESTORE_SKIP_SSL', false),

    // Number of different backups to keep; the oldest ones are deleted
    'keep_latest' => (int) env('BACKUP_KEEP_LATEST', 10),

    /*
    |--------------------------------------------------------------------------
    | Spatie Laravel Backup Configuration
    |--------------------------------------------------------------------------
    */

    'backup' => [

        'name' => (string) env('BACKUP_NAME', 'wadi-alain-backups'),

        'source' => [

            'files' => [
                /*
                 * Database-only backups.
                 * User profile images and attachments remain stored on disk and are
                 * intentionally excluded from backup archives.
                 */
                'include' => [],

                'exclude' => [
                    base_path('vendor'),
                    base_path('node_modules'),
                    storage_path('app/backups'),
                    storage_path('app/backup-temp'),
                ],

                'follow_links' => false,

                'ignore_unreadable_directories' => false,

                'relative_path' => storage_path('app/private'),
            ],

            'databases' => [
                env('DB_CONNECTION', 'mysql'),
            ],
        ],

        'database_dump_compressor' => null,

        'database_dump_file_timestamp_format' => null,

        'database_dump_filename_base' => 'database',

        'database_dump_file_extension' => '',

        'destination' => [
            'compression_method' => class_exists(ZipArchive::class) ? ZipArchive::CM_DEFLATE : 0,

            'compression_level' => 9,

            'filename_prefix' => 'backup-',

            'disks' => [
                env('BACKUP_DISK', 'backups_local'),
            ],

            'continue_on_failure' => false,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        'password' => env('BACKUP_ARCHIVE_PASSWORD'),

        'encryption' => 'default',

        'verify_backup' => true,

        'tries' => 1,

        'retry_delay' => 0,
    ],

    'notifications' => [
        'notifications' => [],
    ],

    'log_channel' => null,

    'monitor_backups' => [
        [
            'name' => (string) env('BACKUP_NAME', 'wadi-alain-backups'),
            'disks' => [env('BACKUP_DISK', 'backups_local')],
            'health_checks' => [
                MaximumAgeInDays::class => 2,
                MaximumStorageInMegabytes::class => 5000,
            ],
        ],
    ],

    'cleanup' => [
        /*
         * Cleanup is executed atomically by BackupRetentionService ONLY AFTER
         * the newly created ZIP passes integrity verification.
         */
        'strategy' => DefaultStrategy::class,

        'default_strategy' => [
            'keep_all_backups_for_days' => 1,
            'keep_daily_backups_for_days' => 1,
            'keep_weekly_backups_for_weeks' => 0,
            'keep_monthly_backups_for_months' => 0,
            'keep_yearly_backups_for_years' => 0,
            'delete_oldest_backups_when_using_more_megabytes_than' => 5000,
        ],
    ],

];
