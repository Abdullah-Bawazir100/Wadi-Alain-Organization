<?php

namespace App\Modules\Settings\Infrastructure\Services;

use App\Modules\Settings\Application\Actions\GetSystemSettingsAction;
use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;

class DatabaseSharingSettingsProvider implements SharingSettingsProviderInterface
{
    public function __construct(
        private readonly GetSystemSettingsAction $getSystemSettingsAction,
    ) {}

    public function defaultDurationHours(): int
    {
        return $this->getSystemSettingsAction->execute()->shareDefaultDurationHours;
    }

    public function allowedDurationsHours(): array
    {
        return $this->getSystemSettingsAction->execute()->shareAllowedDurationsHours;
    }

    public function downloadUrlTtlMinutes(): int
    {
        return $this->getSystemSettingsAction->execute()->shareDownloadUrlTtlMinutes;
    }

    public function allowPasswordProtection(): bool
    {
        return $this->getSystemSettingsAction->execute()->shareAllowPasswordProtection;
    }

    public function allowDownloadByDefault(): bool
    {
        return $this->getSystemSettingsAction->execute()->shareAllowDownload;
    }

    public function allowNeverExpires(): bool
    {
        return $this->getSystemSettingsAction->execute()->shareAllowNeverExpires;
    }

    public function organizationName(): string
    {
        return $this->getSystemSettingsAction->execute()->organizationName;
    }

    public function organizationLogoUrl(): ?string
    {
        return $this->getSystemSettingsAction->execute()->organizationLogoUrl;
    }

    public function sharePortalTitle(): string
    {
        return $this->getSystemSettingsAction->execute()->sharePortalTitle;
    }
}
