<?php

namespace App\Modules\Settings\Application\DTOs;

final readonly class UpdateSystemSettingsDTO
{
    /**
     * @param  list<int>|null  $shareAllowedDurationsHours
     */
    public function __construct(
        public ?int $passwordMinLength = null,
        public ?int $loginMaxAttempts = null,
        public ?int $loginLockoutMinutes = null,
        public ?int $shareDefaultDurationHours = null,
        public ?array $shareAllowedDurationsHours = null,
        public ?int $shareDownloadUrlTtlMinutes = null,
        public ?bool $shareAllowPasswordProtection = null,
        public ?bool $shareAllowDownload = null,
        public ?bool $shareAllowNeverExpires = null,
        public ?string $organizationName = null,
        public bool $hasOrganizationLogoUrl = false,
        public ?string $organizationLogoUrl = null,
        public ?string $sharePortalTitle = null,
        public ?string $backupScheduleTime = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $allowedDurations = null;

        if (array_key_exists('share_allowed_durations_hours', $data) && is_array($data['share_allowed_durations_hours'])) {
            $allowedDurations = array_values(array_unique(array_filter(
                array_map('intval', $data['share_allowed_durations_hours']),
                static fn (int $hours): bool => $hours > 0
            )));
            sort($allowedDurations);
        }

        $hasLogo = array_key_exists('organization_logo_url', $data);
        $rawLogo = $hasLogo && is_string($data['organization_logo_url']) ? trim($data['organization_logo_url']) : null;

        return new self(
            passwordMinLength: array_key_exists('password_min_length', $data) && $data['password_min_length'] !== null
                ? (int) $data['password_min_length']
                : null,
            loginMaxAttempts: array_key_exists('login_max_attempts', $data) && $data['login_max_attempts'] !== null
                ? (int) $data['login_max_attempts']
                : null,
            loginLockoutMinutes: array_key_exists('login_lockout_minutes', $data) && $data['login_lockout_minutes'] !== null
                ? (int) $data['login_lockout_minutes']
                : null,
            shareDefaultDurationHours: array_key_exists('share_default_duration_hours', $data) && $data['share_default_duration_hours'] !== null
                ? (int) $data['share_default_duration_hours']
                : null,
            shareAllowedDurationsHours: $allowedDurations,
            shareDownloadUrlTtlMinutes: array_key_exists('share_download_url_ttl_minutes', $data) && $data['share_download_url_ttl_minutes'] !== null
                ? (int) $data['share_download_url_ttl_minutes']
                : null,
            shareAllowPasswordProtection: array_key_exists('share_allow_password_protection', $data) && $data['share_allow_password_protection'] !== null
                ? filter_var($data['share_allow_password_protection'], FILTER_VALIDATE_BOOLEAN)
                : null,
            shareAllowDownload: array_key_exists('share_allow_download', $data) && $data['share_allow_download'] !== null
                ? filter_var($data['share_allow_download'], FILTER_VALIDATE_BOOLEAN)
                : null,
            shareAllowNeverExpires: array_key_exists('share_allow_never_expires', $data) && $data['share_allow_never_expires'] !== null
                ? filter_var($data['share_allow_never_expires'], FILTER_VALIDATE_BOOLEAN)
                : null,
            organizationName: array_key_exists('organization_name', $data) && is_string($data['organization_name']) && trim($data['organization_name']) !== ''
                ? trim($data['organization_name'])
                : null,
            hasOrganizationLogoUrl: $hasLogo,
            organizationLogoUrl: ($rawLogo !== null && $rawLogo !== '') ? $rawLogo : null,
            sharePortalTitle: array_key_exists('share_portal_title', $data) && is_string($data['share_portal_title']) && trim($data['share_portal_title']) !== ''
                ? trim($data['share_portal_title'])
                : null,
            backupScheduleTime: array_key_exists('backup_schedule_time', $data) && is_string($data['backup_schedule_time']) && trim($data['backup_schedule_time']) !== ''
                ? trim($data['backup_schedule_time'])
                : null,
        );
    }
}
