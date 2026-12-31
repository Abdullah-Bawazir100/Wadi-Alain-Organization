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
        // Forget copies that were deleted since
        $history = array_filter(
            $this->history($disk),
            static fn (string $path): bool => Storage::disk($disk)->exists($path),
            ARRAY_FILTER_USE_KEY
        );
        $history[$backupPath] = $fingerprint;

        $record = [
            'fingerprint' => $fingerprint,
            'disk' => $disk,
            'path' => $backupPath,
            'created_at' => now()->toISOString(),
            'history' => $history,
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

    /**
     * Fingerprint of every kept backup, by path. Records saved before several copies were
     * kept only describe the latest one.
     *
     * @return array<string, string>
     */
    public function history(string $disk): array
    {
        $record = Cache::get($this->cacheKey($disk));

        if (! is_array($record)) {
            try {
                $record = json_decode((string) Storage::disk($disk)->get($this->metadataPath()), true);
            } catch (Throwable) {
                $record = null;
            }
        }

        if (! is_array($record)) {
            return [];
        }

        if (is_array($record['history'] ?? null)) {
            return array_filter($record['history'], 'is_string');
        }

        return is_string($record['path'] ?? null) && is_string($record['fingerprint'] ?? null)
            ? [$record['path'] => $record['fingerprint']]
            : [];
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
