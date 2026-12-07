<?php

namespace App\Modules\Settings\Application\Actions;

use App\Modules\Settings\Application\DTOs\SystemSettingsDTO;
use App\Modules\Settings\Domain\Enums\SettingKey;
use App\Modules\Settings\Domain\Repositories\SettingRepositoryInterface;

class GetSystemSettingsAction
{
    public function __construct(
        private readonly SettingRepositoryInterface $settingRepository,
    ) {}

    public function execute(): SystemSettingsDTO
    {
        $stored = $this->settingRepository->getAllKeyValues();

        return new SystemSettingsDTO(
            passwordMinLength: $this->resolveInt($stored, SettingKey::PASSWORD_MIN_LENGTH),
            loginMaxAttempts: $this->resolveInt($stored, SettingKey::LOGIN_MAX_ATTEMPTS),
            loginLockoutMinutes: $this->resolveInt($stored, SettingKey::LOGIN_LOCKOUT_MINUTES),
        );
    }

    /**
     * @param  array<string, string|null>  $stored
     */
    private function resolveInt(array $stored, SettingKey $key): int
    {
        $raw = $stored[$key->value] ?? null;

        if ($raw === null || ! is_numeric($raw)) {
            return $key->defaultInt();
        }

        return max(1, (int) $raw);
    }
}
