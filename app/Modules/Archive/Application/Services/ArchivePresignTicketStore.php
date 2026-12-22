<?php

namespace App\Modules\Archive\Application\Services;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;

class ArchivePresignTicketStore
{
    public const KEY_PREFIX = 'archive:presign:';

    public function __construct(
        private readonly ?CacheRepository $cache = null,
    ) {}

    public function issue(
        string $storageKey,
        int $folderId,
        ?string $thumbnailKey,
        ?string $mimeType,
        int $ttlMinutes,
    ): void {
        $store = $this->resolveStore();

        if ($store === null) {
            return;
        }

        $store->put(
            self::key($storageKey),
            [
                'folder_id' => $folderId,
                'thumbnail_key' => $thumbnailKey,
                'mime_type' => $mimeType,
            ],
            max(60, $ttlMinutes * 60),
        );
    }

    /**
     * @return array{folder_id: int, thumbnail_key: string|null, mime_type: string|null}|null
     */
    public function find(string $storageKey): ?array
    {
        $store = $this->resolveStore();

        if ($store === null) {
            return null;
        }

        $ticket = $store->get(self::key($storageKey));

        if (! is_array($ticket) || ! isset($ticket['folder_id'])) {
            return null;
        }

        return [
            'folder_id' => (int) $ticket['folder_id'],
            'thumbnail_key' => isset($ticket['thumbnail_key']) && is_string($ticket['thumbnail_key'])
                ? $ticket['thumbnail_key']
                : null,
            'mime_type' => isset($ticket['mime_type']) && is_string($ticket['mime_type'])
                ? $ticket['mime_type']
                : null,
        ];
    }

    public function consume(string $storageKey): void
    {
        $store = $this->resolveStore();

        if ($store === null) {
            return;
        }

        $store->forget(self::key($storageKey));
    }

    public static function key(string $storageKey): string
    {
        return self::KEY_PREFIX.$storageKey;
    }

    private function resolveStore(): ?CacheRepository
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        if (function_exists('app') && app()->bound('cache')) {
            return Cache::store();
        }

        return null;
    }
}
