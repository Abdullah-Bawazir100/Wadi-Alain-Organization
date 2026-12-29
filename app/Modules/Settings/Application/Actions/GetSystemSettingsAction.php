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

        $allowedDurations = $this->resolveIntList($stored, SettingKey::SHARE_ALLOWED_DURATIONS_HOURS);
        $defaultDuration = $this->resolveInt($stored, SettingKey::SHARE_DEFAULT_DURATION_HOURS);

        return new SystemSettingsDTO(
            passwordMinLength: $this->resolveInt($stored, SettingKey::PASSWORD_MIN_LENGTH),
            loginMaxAttempts: $this->resolveInt($stored, SettingKey::LOGIN_MAX_ATTEMPTS),
            loginLockoutMinutes: $this->resolveInt($stored, SettingKey::LOGIN_LOCKOUT_MINUTES),
            shareDefaultDurationHours: $defaultDuration,
            shareAllowedDurationsHours: $allowedDurations,
            shareDownloadUrlTtlMinutes: $this->resolveInt($stored, SettingKey::SHARE_DOWNLOAD_URL_TTL_MINUTES),
            shareAllowPasswordProtection: $this->resolveBool($stored, SettingKey::SHARE_ALLOW_PASSWORD_PROTECTION),
            shareAllowDownload: $this->resolveBool($stored, SettingKey::SHARE_ALLOW_DOWNLOAD),
            shareAllowNeverExpires: $this->resolveBool($stored, SettingKey::SHARE_ALLOW_NEVER_EXPIRES),
            organizationName: $this->resolveString($stored, SettingKey::ORGANIZATION_NAME)
                ?? (SettingKey::ORGANIZATION_NAME->defaultString() ?? 'مؤسسة وادي العين للتنمية الاجتماعية'),
            organizationLogoUrl: $this->resolveNullableString($stored, SettingKey::ORGANIZATION_LOGO_URL),
            sharePortalTitle: $this->resolveString($stored, SettingKey::SHARE_PORTAL_TITLE)
                ?? (SettingKey::SHARE_PORTAL_TITLE->defaultString() ?? 'بوابة مشاركة الملفات الآمنة'),
            backupScheduleTime: $this->resolveString($stored, SettingKey::BACKUP_SCHEDULE_TIME)
                ?? (SettingKey::BACKUP_SCHEDULE_TIME->defaultString() ?? '02:00'),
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

    /**
     * @param  array<string, string|null>  $stored
     * @return list<int>
     */
    private function resolveIntList(array $stored, SettingKey $key): array
    {
        $raw = $stored[$key->value] ?? null;

        if (! is_string($raw) || trim($raw) === '') {
            return $key->defaultIntList();
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return $key->defaultIntList();
        }

        $clean = array_values(array_unique(array_filter(
            array_map('intval', $decoded),
            static fn (int $hours): bool => $hours > 0
        )));

        if ($clean === []) {
            return $key->defaultIntList();
        }

        sort($clean);

        return $clean;
    }

    /**
     * @param  array<string, string|null>  $stored
     */
    private function resolveBool(array $stored, SettingKey $key): bool
    {
        $raw = $stored[$key->value] ?? null;

        if ($raw === null || trim($raw) === '') {
            return $key->defaultBool();
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<string, string|null>  $stored
     */
    private function resolveString(array $stored, SettingKey $key): ?string
    {
        $raw = $stored[$key->value] ?? null;

        if (! is_string($raw) || trim($raw) === '') {
            return $key->defaultString();
        }

        return trim($raw);
    }

    /**
     * @param  array<string, string|null>  $stored
     */
    private function resolveNullableString(array $stored, SettingKey $key): ?string
    {
        if (array_key_exists($key->value, $stored)) {
            $raw = $stored[$key->value];

            return (is_string($raw) && trim($raw) !== '') ? trim($raw) : null;
        }

        return $key->defaultString();
    }
}
