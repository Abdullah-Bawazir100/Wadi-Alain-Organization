<?php

namespace App\Modules\Backups\Application\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BackupFingerprintStore
{
    public const CACHE_KEY = 'system-backup:last-fingerprint';

    /**
     * Persist the fingerprint of the latest verified backup in both cache and backup disk metadata.
     */
    public function save(string $disk, string $backupPath, string $fingerprint): void
    {
        $record = [
            'fingerprint' => $fingerprint,
            'disk' => $disk,
            'path' => $backupPath,
            'created_at' => now()->toISOString(),
        ];

        Cache::forever($this->cacheKey($disk), $record);

        try {
            Storage::disk($disk)->put(
                $this->metadataPath(),
                json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}'
            );
        } catch (Throwable) {
            // Cache copy remains authoritative if metadata write fails
        }
    }

    /**
     * @return array{fingerprint: string, disk: string, path: string, created_at: string|null}|null
     */
    public function get(string $disk): ?array
    {
        $cached = Cache::get($this->cacheKey($disk));

        if (is_array($cached) && isset($cached['fingerprint'], $cached['path']) && is_string($cached['fingerprint'])) {
            return [
                'fingerprint' => $cached['fingerprint'],
                'disk' => (string) ($cached['disk'] ?? $disk),
                'path' => (string) $cached['path'],
                'created_at' => isset($cached['created_at']) && is_string($cached['created_at'])
                    ? $cached['created_at']
                    : null,
            ];
        }

        try {
            $filesystem = Storage::disk($disk);
            $metaPath = $this->metadataPath();

            if (! $filesystem->exists($metaPath)) {
                return null;
            }

            $decoded = json_decode((string) $filesystem->get($metaPath), true);

            if (! is_array($decoded) || ! isset($decoded['fingerprint'], $decoded['path']) || ! is_string($decoded['fingerprint'])) {
                return null;
            }

            Cache::forever($this->cacheKey($disk), $decoded);

            return [
                'fingerprint' => $decoded['fingerprint'],
                'disk' => (string) ($decoded['disk'] ?? $disk),
                'path' => (string) $decoded['path'],
                'created_at' => isset($decoded['created_at']) && is_string($decoded['created_at'])
                    ? $decoded['created_at']
                    : null,
            ];
        } catch (Throwable) {
            return null;
        }
    }

    private function cacheKey(string $disk): string
    {
        return self::CACHE_KEY.':'.$disk;
    }

    private function metadataPath(): string
    {
        $backupName = trim((string) config('backup.backup.name', 'wadi-alain-backups'), '/');

        return "{$backupName}/last-fingerprint.json";
    }
}
