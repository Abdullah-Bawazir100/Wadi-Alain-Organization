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
            ],
            SettingKey::LOGIN_MAX_ATTEMPTS->value => [
                'enum' => SettingKey::LOGIN_MAX_ATTEMPTS,
                'old' => $current->loginMaxAttempts,
                'new' => $dto->loginMaxAttempts,
            ],
            SettingKey::LOGIN_LOCKOUT_MINUTES->value => [
                'enum' => SettingKey::LOGIN_LOCKOUT_MINUTES,
                'old' => $current->loginLockoutMinutes,
                'new' => $dto->loginLockoutMinutes,
            ],
        ];

        $toUpsert = [];
        $oldChanged = [];
        $newChanged = [];
        $changedLabels = [];

        foreach ($candidates as $key => $candidate) {
            if ($candidate['new'] === null) {
                continue;
            }

            /** @var SettingKey $settingKey */
            $settingKey = $candidate['enum'];

            $toUpsert[$key] = [
                'value' => (string) $candidate['new'],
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
