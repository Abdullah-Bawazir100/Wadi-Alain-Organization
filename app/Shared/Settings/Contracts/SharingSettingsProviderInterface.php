<?php

namespace App\Shared\Settings\Contracts;

interface SharingSettingsProviderInterface
{
    public function defaultDurationHours(): int;

    /**
     * @return list<int>
     */
    public function allowedDurationsHours(): array;

    public function downloadUrlTtlMinutes(): int;

    public function allowPasswordProtection(): bool;

    public function allowDownloadByDefault(): bool;

    public function allowNeverExpires(): bool;

    public function organizationName(): string;

    public function organizationLogoUrl(): ?string;

    public function sharePortalTitle(): string;
}
