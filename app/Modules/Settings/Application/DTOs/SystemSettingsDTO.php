<?php

namespace App\Modules\Settings\Application\DTOs;

final readonly class SystemSettingsDTO
{
    /**
     * @param  list<int>  $shareAllowedDurationsHours
     */
    public function __construct(
        public int $passwordMinLength,
        public int $loginMaxAttempts,
        public int $loginLockoutMinutes,
        public int $shareDefaultDurationHours = 24,
        public array $shareAllowedDurationsHours = [24, 48, 168],
        public int $shareDownloadUrlTtlMinutes = 10,
        public bool $shareAllowPasswordProtection = true,
        public bool $shareAllowDownload = true,
        public bool $shareAllowNeverExpires = true,
        public string $organizationName = 'مؤسسة وادي العين للتنمية الاجتماعية',
        public ?string $organizationLogoUrl = null,
        public string $sharePortalTitle = 'بوابة مشاركة الملفات الآمنة',
        public string $backupScheduleTime = '02:00',
    ) {}

    /**
     * @return array{
     *     password_min_length: int,
     *     login_max_attempts: int,
     *     login_lockout_minutes: int,
     *     share_default_duration_hours: int,
     *     share_allowed_durations_hours: list<int>,
     *     share_download_url_ttl_minutes: int,
     *     share_allow_password_protection: bool,
     *     share_allow_download: bool,
     *     share_allow_never_expires: bool,
     *     organization_name: string,
     *     organization_logo_url: ?string,
     *     share_portal_title: string,
     *     backup_schedule_time: string
     * }
     */
    public function toArray(): array
    {
        return [
            'password_min_length' => $this->passwordMinLength,
            'login_max_attempts' => $this->loginMaxAttempts,
            'login_lockout_minutes' => $this->loginLockoutMinutes,
            'share_default_duration_hours' => $this->shareDefaultDurationHours,
            'share_allowed_durations_hours' => $this->shareAllowedDurationsHours,
            'share_download_url_ttl_minutes' => $this->shareDownloadUrlTtlMinutes,
            'share_allow_password_protection' => $this->shareAllowPasswordProtection,
            'share_allow_download' => $this->shareAllowDownload,
            'share_allow_never_expires' => $this->shareAllowNeverExpires,
            'organization_name' => $this->organizationName,
            'organization_logo_url' => $this->organizationLogoUrl,
            'share_portal_title' => $this->sharePortalTitle,
            'backup_schedule_time' => $this->backupScheduleTime,
        ];
    }
}
