<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use App\Modules\Settings\Domain\Enums\SettingKey;
use Illuminate\Database\Seeder;

class SystemSettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (SettingKey::cases() as $settingKey) {
            SystemSetting::query()->firstOrCreate(
                ['key' => $settingKey->value],
                [
                    'value' => (string) $settingKey->defaultInt(),
                    'group' => $settingKey->group(),
                ]
            );
        }
    }
}
