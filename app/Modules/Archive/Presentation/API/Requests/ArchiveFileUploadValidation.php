<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use Closure;

final class ArchiveFileUploadValidation
{
    public const MAX_FILES_PER_REQUEST = 20;

    public const MAX_BATCH_IDS_PER_REQUEST = 50;

    public const MAX_FILE_SIZE_BYTES = 52428800; // 50 MB

    private const BLOCKED_EXTENSIONS = [
        'php',
        'phtml',
        'phar',
        'php3',
        'php4',
        'php5',
        'exe',
        'bat',
        'cmd',
        'com',
        'msi',
        'sh',
    ];

    /**
     * Normalize flat single-file fields into a single-element `files` array
     * so callers can submit either one file directly or multiple under `files`.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $itemFields
     * @return array<string, mixed>
     */
    public static function normalizeFilesPayload(array $data, array $itemFields): array
    {
        if (array_key_exists('files', $data)) {
            $rawFiles = $data['files'];

            if (is_string($rawFiles)) {
                $trimmed = trim($rawFiles);

                if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                    $decoded = json_decode($trimmed, true);

                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $rawFiles = $decoded;
                    }
                }
            }

            if (is_array($rawFiles) && ! array_is_list($rawFiles)) {
                $rawFiles = [$rawFiles];
            }

            $data['files'] = $rawFiles;

            return $data;
        }

        $singleItem = [];

        foreach ($itemFields as $field) {
            if (array_key_exists($field, $data)) {
                $singleItem[$field] = $data[$field];
            }
        }

        if ($singleItem !== []) {
            $data['files'] = [$singleItem];
        }

        return $data;
    }

    /**
     * Normalize single/array/JSON/comma-separated ID inputs into a uniform list under `$targetKey`.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $sourceKeys  Checked in priority order (e.g. ['folder_ids', 'ids', 'folder_id'])
     * @return array<string, mixed>
     */
    public static function normalizeIdsPayload(array $data, array $sourceKeys, string $targetKey): array
    {
        $raw = null;

        foreach ($sourceKeys as $key) {
            if (array_key_exists($key, $data)) {
                $raw = $data[$key];
                break;
            }
        }

        if ($raw === null) {
            return $data;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);

            if (str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                $raw = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : $raw;
            } elseif ($trimmed !== '') {
                $raw = array_values(array_filter(
                    array_map('trim', explode(',', $trimmed)),
                    static fn (string $value): bool => $value !== ''
                ));
            }
        } elseif (is_int($raw)) {
            $raw = [$raw];
        }

        $data[$targetKey] = $raw;

        return $data;
    }

    public static function isBlockedExtension(string $extension): bool
    {
        $ext = strtolower(ltrim(trim($extension), '.'));

        return $ext !== '' && in_array($ext, self::BLOCKED_EXTENSIONS, true);
    }

    /**
     * Validate that a filename does not carry a blocked executable extension.
     */
    public static function safeFileNameRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value)) {
                return;
            }

            $ext = strtolower((string) pathinfo(trim($value), PATHINFO_EXTENSION));

            if ($ext !== '' && self::isBlockedExtension($ext)) {
                $fail('نوع الملف المرفوع غير مسموح به لأسباب أمنية.');
            }
        };
    }
}
