<?php

namespace App\Modules\Settings\Infrastructure\Repositories;

use App\Models\SystemSetting;
use App\Modules\Settings\Domain\Repositories\SettingRepositoryInterface;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SettingRepositoryImplementation implements SettingRepositoryInterface
{
    private const CACHE_KEY = 'system_settings:all_key_values';

    public function __construct(
        private readonly CacheRepository $cache,
    ) {}

    public function getAllKeyValues(): array
    {
        /** @var array<string, string|null>|null $cached */
        $cached = $this->cache->get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            /** @var array<string, string|null> $settings */
            $settings = SystemSetting::query()
                ->pluck('value', 'key')
                ->all();
        } catch (QueryException) {
            return [];
        }

        $this->cache->forever(self::CACHE_KEY, $settings);

        return $settings;
    }

    public function upsertMany(array $settings, ?int $updatedBy = null): void
    {
        if ($settings === []) {
            return;
        }

        DB::transaction(static function () use ($settings, $updatedBy): void {
            foreach ($settings as $key => $payload) {
                SystemSetting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => $payload['value'],
                        'group' => $payload['group'],
                        'updated_by' => $updatedBy,
                    ]
                );
            }
        });

        $this->clearCache();
    }

    public function clearCache(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }
}
