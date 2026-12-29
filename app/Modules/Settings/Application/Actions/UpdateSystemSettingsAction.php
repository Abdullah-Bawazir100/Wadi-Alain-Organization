<?php

namespace App\Modules\Settings\Application\Actions;

use App\Models\User;
use App\Modules\Settings\Application\DTOs\SystemSettingsDTO;
use App\Modules\Settings\Application\DTOs\UpdateSystemSettingsDTO;
use App\Modules\Settings\Domain\Enums\SettingKey;
use App\Modules\Settings\Domain\Repositories\SettingRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class UpdateSystemSettingsAction
{
    public function __construct(
        private readonly SettingRepositoryInterface $settingRepository,
        private readonly GetSystemSettingsAction $getSystemSettingsAction,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
    ) {}

    public function execute(UpdateSystemSettingsDTO $dto, ?User $actor = null): SystemSettingsDTO
    {
        $current = $this->getSystemSettingsAction->execute();

        $candidates = [
            SettingKey::PASSWORD_MIN_LENGTH->value => [
                'enum' => SettingKey::PASSWORD_MIN_LENGTH,
                'old' => $current->passwordMinLength,
                'new' => $dto->passwordMinLength,
                'stored' => $dto->passwordMinLength !== null ? (string) $dto->passwordMinLength : null,
                'provided' => $dto->passwordMinLength !== null,
            ],
            SettingKey::LOGIN_MAX_ATTEMPTS->value => [
                'enum' => SettingKey::LOGIN_MAX_ATTEMPTS,
                'old' => $current->loginMaxAttempts,
                'new' => $dto->loginMaxAttempts,
                'stored' => $dto->loginMaxAttempts !== null ? (string) $dto->loginMaxAttempts : null,
                'provided' => $dto->loginMaxAttempts !== null,
            ],
            SettingKey::LOGIN_LOCKOUT_MINUTES->value => [
                'enum' => SettingKey::LOGIN_LOCKOUT_MINUTES,
                'old' => $current->loginLockoutMinutes,
                'new' => $dto->loginLockoutMinutes,
                'stored' => $dto->loginLockoutMinutes !== null ? (string) $dto->loginLockoutMinutes : null,
                'provided' => $dto->loginLockoutMinutes !== null,
            ],
            SettingKey::SHARE_DEFAULT_DURATION_HOURS->value => [
                'enum' => SettingKey::SHARE_DEFAULT_DURATION_HOURS,
                'old' => $current->shareDefaultDurationHours,
                'new' => $dto->shareDefaultDurationHours,
                'stored' => $dto->shareDefaultDurationHours !== null ? (string) $dto->shareDefaultDurationHours : null,
                'provided' => $dto->shareDefaultDurationHours !== null,
            ],
            SettingKey::SHARE_ALLOWED_DURATIONS_HOURS->value => [
                'enum' => SettingKey::SHARE_ALLOWED_DURATIONS_HOURS,
                'old' => $current->shareAllowedDurationsHours,
                'new' => $dto->shareAllowedDurationsHours,
                'stored' => $dto->shareAllowedDurationsHours !== null ? (string) json_encode($dto->shareAllowedDurationsHours) : null,
                'provided' => $dto->shareAllowedDurationsHours !== null,
            ],
            SettingKey::SHARE_DOWNLOAD_URL_TTL_MINUTES->value => [
                'enum' => SettingKey::SHARE_DOWNLOAD_URL_TTL_MINUTES,
                'old' => $current->shareDownloadUrlTtlMinutes,
                'new' => $dto->shareDownloadUrlTtlMinutes,
                'stored' => $dto->shareDownloadUrlTtlMinutes !== null ? (string) $dto->shareDownloadUrlTtlMinutes : null,
                'provided' => $dto->shareDownloadUrlTtlMinutes !== null,
            ],
            SettingKey::SHARE_ALLOW_PASSWORD_PROTECTION->value => [
                'enum' => SettingKey::SHARE_ALLOW_PASSWORD_PROTECTION,
                'old' => $current->shareAllowPasswordProtection,
                'new' => $dto->shareAllowPasswordProtection,
                'stored' => $dto->shareAllowPasswordProtection !== null ? ($dto->shareAllowPasswordProtection ? '1' : '0') : null,
                'provided' => $dto->shareAllowPasswordProtection !== null,
            ],
            SettingKey::SHARE_ALLOW_DOWNLOAD->value => [
                'enum' => SettingKey::SHARE_ALLOW_DOWNLOAD,
                'old' => $current->shareAllowDownload,
                'new' => $dto->shareAllowDownload,
                'stored' => $dto->shareAllowDownload !== null ? ($dto->shareAllowDownload ? '1' : '0') : null,
                'provided' => $dto->shareAllowDownload !== null,
            ],
            SettingKey::SHARE_ALLOW_NEVER_EXPIRES->value => [
                'enum' => SettingKey::SHARE_ALLOW_NEVER_EXPIRES,
                'old' => $current->shareAllowNeverExpires,
                'new' => $dto->shareAllowNeverExpires,
                'stored' => $dto->shareAllowNeverExpires !== null ? ($dto->shareAllowNeverExpires ? '1' : '0') : null,
                'provided' => $dto->shareAllowNeverExpires !== null,
            ],
            SettingKey::ORGANIZATION_NAME->value => [
                'enum' => SettingKey::ORGANIZATION_NAME,
                'old' => $current->organizationName,
                'new' => $dto->organizationName,
                'stored' => $dto->organizationName,
                'provided' => $dto->organizationName !== null,
            ],
            SettingKey::ORGANIZATION_LOGO_URL->value => [
                'enum' => SettingKey::ORGANIZATION_LOGO_URL,
                'old' => $current->organizationLogoUrl,
                'new' => $dto->organizationLogoUrl,
                'stored' => $dto->organizationLogoUrl,
                'provided' => $dto->hasOrganizationLogoUrl,
            ],
            SettingKey::SHARE_PORTAL_TITLE->value => [
                'enum' => SettingKey::SHARE_PORTAL_TITLE,
                'old' => $current->sharePortalTitle,
                'new' => $dto->sharePortalTitle,
                'stored' => $dto->sharePortalTitle,
                'provided' => $dto->sharePortalTitle !== null,
            ],
            SettingKey::BACKUP_SCHEDULE_TIME->value => [
                'enum' => SettingKey::BACKUP_SCHEDULE_TIME,
                'old' => $current->backupScheduleTime,
                'new' => $dto->backupScheduleTime,
                'stored' => $dto->backupScheduleTime,
                'provided' => $dto->backupScheduleTime !== null,
            ],
        ];

        $toUpsert = [];
        $oldChanged = [];
        $newChanged = [];
        $changedLabels = [];

        foreach ($candidates as $key => $candidate) {
            if (! $candidate['provided']) {
                continue;
            }

            /** @var SettingKey $settingKey */
            $settingKey = $candidate['enum'];

            $toUpsert[$key] = [
                'value' => $candidate['stored'],
                'group' => $settingKey->group(),
            ];

            if ($candidate['new'] !== $candidate['old']) {
                $oldChanged[$key] = $candidate['old'];
                $newChanged[$key] = $candidate['new'];
                $changedLabels[] = $settingKey->label();
            }
        }

        if ($toUpsert === []) {
            return $current;
        }

        $this->settingRepository->upsertMany($toUpsert, $actor?->id);
        $this->cacheInvalidator->clear();

        if ($newChanged !== []) {
            $summary = implode('، ', $changedLabels);

            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'settings',
                event: ActivityEvent::UPDATED->value,
                description: "تم تحديث إعدادات النظام ({$summary}).",
                causer: $actor,
                properties: [
                    'old' => $oldChanged,
                    'new' => $newChanged,
                ],
            ));
        }

        return $this->getSystemSettingsAction->execute();
    }
}
