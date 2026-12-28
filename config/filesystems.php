<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    'attachments_disk' => env('ATTACHMENTS_DISK', env('FILESYSTEM_DISK', 'local')),

    'archive_disk' => env('ARCHIVE_DISK', 's3'),

    'archive_staging_disk' => env('ARCHIVE_STAGING_DISK', 'local'),

    'archive_root_folder' => env('ARCHIVE_S3_ROOT_FOLDER', 'wadi-alain-archive'),

    'archive_signed_url_ttl_minutes' => (int) env('ARCHIVE_SIGNED_URL_TTL_MINUTES', 30),

    'archive_upload_url_ttl_minutes' => (int) env('ARCHIVE_UPLOAD_URL_TTL_MINUTES', 15),

    'archive_upload_queue' => env('ARCHIVE_UPLOAD_QUEUE', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'retries' => max(0, (int) env('AWS_S3_RETRIES', 2)),
            'http' => array_filter([
                'connect_timeout' => max(1.0, (float) env('AWS_S3_CONNECT_TIMEOUT', 5)),
                'timeout' => max(1.0, (float) env('AWS_S3_TIMEOUT', 20)),
                'curl' => (bool) env('AWS_S3_FORCE_IPV4', true)
                    && defined('CURLOPT_IPRESOLVE')
                    && defined('CURL_IPRESOLVE_V4')
                    ? [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]
                    : null,
            ], static fn (mixed $value): bool => $value !== null),
            'throw' => (bool) env('AWS_S3_THROW', true),
            'report' => false,
        ],

        'backups_local' => [
            'driver' => 'local',
            'root' => storage_path('app/backups'),
            'throw' => true,
            'report' => false,
        ],

        'backups_s3' => [
            'driver' => 's3',
            'key' => env('BACKUP_AWS_ACCESS_KEY_ID') ?: env('AWS_ACCESS_KEY_ID'),
            'secret' => env('BACKUP_AWS_SECRET_ACCESS_KEY') ?: env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('BACKUP_AWS_DEFAULT_REGION') ?: env('AWS_DEFAULT_REGION'),
            'bucket' => env('BACKUP_AWS_BUCKET'),
            'root' => trim((string) env('BACKUP_AWS_PREFIX', 'backups'), '/'),
            'use_path_style_endpoint' => env('BACKUP_AWS_USE_PATH_STYLE_ENDPOINT', env('AWS_USE_PATH_STYLE_ENDPOINT', false)),
            'retries' => max(0, (int) env('AWS_S3_RETRIES', 2)),
            'http' => array_filter([
                'connect_timeout' => max(1.0, (float) env('AWS_S3_CONNECT_TIMEOUT', 5)),
                'timeout' => max(30.0, (float) env('BACKUP_AWS_TIMEOUT', 300)),
                'curl' => (bool) env('AWS_S3_FORCE_IPV4', true)
                    && defined('CURLOPT_IPRESOLVE')
                    && defined('CURL_IPRESOLVE_V4')
                    ? [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]
                    : null,
            ], static fn (mixed $value): bool => $value !== null),
            'throw' => true,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
