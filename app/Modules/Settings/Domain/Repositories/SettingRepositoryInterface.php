<?php

namespace App\Modules\Settings\Domain\Repositories;

interface SettingRepositoryInterface
{
    /**
     * @return array<string, string|null>
     */
    public function getAllKeyValues(): array;

    /**
     * @param  array<string, array{value: string, group: string}>  $settings
     */
    public function upsertMany(array $settings, ?int $updatedBy = null): void;

    public function clearCache(): void;
}
