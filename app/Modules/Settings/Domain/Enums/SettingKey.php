<?php

namespace App\Modules\Settings\Domain\Enums;

enum SettingKey: string
{
    case PASSWORD_MIN_LENGTH = 'password_min_length';
    case LOGIN_MAX_ATTEMPTS = 'login_max_attempts';
    case LOGIN_LOCKOUT_MINUTES = 'login_lockout_minutes';

    // Sharing Policies
    case SHARE_DEFAULT_DURATION_HOURS = 'share_default_duration_hours';
    case SHARE_ALLOWED_DURATIONS_HOURS = 'share_allowed_durations_hours';
    case SHARE_DOWNLOAD_URL_TTL_MINUTES = 'share_download_url_ttl_minutes';
    case SHARE_ALLOW_PASSWORD_PROTECTION = 'share_allow_password_protection';
    case SHARE_ALLOW_DOWNLOAD = 'share_allow_download';
    case SHARE_ALLOW_NEVER_EXPIRES = 'share_allow_never_expires';

    // Institutional Branding
    case ORGANIZATION_NAME = 'organization_name';
    case ORGANIZATION_LOGO_URL = 'organization_logo_url';
    case SHARE_PORTAL_TITLE = 'share_portal_title';

    // Backups
    case BACKUP_SCHEDULE_TIME = 'backup_schedule_time';

    public function group(): string
    {
        return match ($this) {
            self::PASSWORD_MIN_LENGTH,
            self::LOGIN_MAX_ATTEMPTS,
            self::LOGIN_LOCKOUT_MINUTES => 'security',

            self::SHARE_DEFAULT_DURATION_HOURS,
            self::SHARE_ALLOWED_DURATIONS_HOURS,
            self::SHARE_DOWNLOAD_URL_TTL_MINUTES,
            self::SHARE_ALLOW_PASSWORD_PROTECTION,
            self::SHARE_ALLOW_DOWNLOAD,
            self::SHARE_ALLOW_NEVER_EXPIRES => 'sharing',

            self::ORGANIZATION_NAME,
            self::ORGANIZATION_LOGO_URL,
            self::SHARE_PORTAL_TITLE => 'branding',

            self::BACKUP_SCHEDULE_TIME => 'backups',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::PASSWORD_MIN_LENGTH => 'الحد الأدنى لطول كلمة المرور',
            self::LOGIN_MAX_ATTEMPTS => 'عدد المحاولات الفاشلة لتسجيل الدخول',
            self::LOGIN_LOCKOUT_MINUTES => 'مدة إقفال تسجيل الدخول بالدقائق',

            self::SHARE_DEFAULT_DURATION_HOURS => 'مدة المشاركة الافتراضية بالساعات',
            self::SHARE_ALLOWED_DURATIONS_HOURS => 'مدد المشاركة المسموح بها بالساعات',
            self::SHARE_DOWNLOAD_URL_TTL_MINUTES => 'مدة صلاحية رابط تنزيل الملف بالدقائق',
            self::SHARE_ALLOW_PASSWORD_PROTECTION => 'السماح بحماية روابط المشاركة بكلمة مرور',
            self::SHARE_ALLOW_DOWNLOAD => 'السماح الافتراضي بتنزيل الملفات المشاركة',
            self::SHARE_ALLOW_NEVER_EXPIRES => 'السماح بإنشاء روابط مشاركة مفتوحة المدة',

            self::ORGANIZATION_NAME => 'اسم المؤسسة',
            self::ORGANIZATION_LOGO_URL => 'رابط شعار المؤسسة',
            self::SHARE_PORTAL_TITLE => 'عنوان بوابة مشاركة الملفات',

            self::BACKUP_SCHEDULE_TIME => 'توقيت النسخ الاحتياطي التلقائي اليومي',
        };
    }

    public function defaultInt(): int
    {
        return match ($this) {
            self::PASSWORD_MIN_LENGTH => $this->configInt('auth.password_min_length', 8),
            self::LOGIN_MAX_ATTEMPTS => $this->configInt('auth.login_lockout.max_attempts', 5),
            self::LOGIN_LOCKOUT_MINUTES => $this->configInt('auth.login_lockout.decay_minutes', 15),
            self::SHARE_DEFAULT_DURATION_HOURS => $this->configInt('sharing.default_duration_hours', 24),
            self::SHARE_DOWNLOAD_URL_TTL_MINUTES => $this->configInt('sharing.download_url_ttl_minutes', 10),
            default => 0,
        };
    }

    public function defaultBool(): bool
    {
        return match ($this) {
            self::SHARE_ALLOW_PASSWORD_PROTECTION => $this->configBool('sharing.allow_password_protection', true),
            self::SHARE_ALLOW_DOWNLOAD => $this->configBool('sharing.allow_download', true),
            self::SHARE_ALLOW_NEVER_EXPIRES => $this->configBool('sharing.allow_never_expires', true),
            default => false,
        };
    }

    /**
     * @return list<int>
     */
    public function defaultIntList(): array
    {
        if ($this === self::SHARE_ALLOWED_DURATIONS_HOURS) {
            $configured = function_exists('app') && app()->bound('config')
                ? config('sharing.allowed_durations_hours', [24, 48, 168])
                : [24, 48, 168];

            if (is_array($configured)) {
                $clean = array_values(array_unique(array_filter(
                    array_map('intval', $configured),
                    static fn (int $hours): bool => $hours > 0
                )));

                if ($clean !== []) {
                    sort($clean);

                    return $clean;
                }
            }

            return [24, 48, 168];
        }

        return [];
    }

    public function defaultString(): ?string
    {
        return match ($this) {
            self::ORGANIZATION_NAME => $this->configString('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية'),
            self::ORGANIZATION_LOGO_URL => $this->configNullableString('sharing.organization_logo_url'),
            self::SHARE_PORTAL_TITLE => $this->configString('sharing.portal_title', 'بوابة مشاركة الملفات الآمنة'),
            self::BACKUP_SCHEDULE_TIME => $this->configString('backup.schedule_time', '02:00'),
            default => null,
        };
    }

    public function defaultRawValue(): ?string
    {
        return match ($this) {
            self::PASSWORD_MIN_LENGTH,
            self::LOGIN_MAX_ATTEMPTS,
            self::LOGIN_LOCKOUT_MINUTES,
            self::SHARE_DEFAULT_DURATION_HOURS,
            self::SHARE_DOWNLOAD_URL_TTL_MINUTES => (string) $this->defaultInt(),

            self::SHARE_ALLOWED_DURATIONS_HOURS => (string) json_encode($this->defaultIntList()),

            self::SHARE_ALLOW_PASSWORD_PROTECTION,
            self::SHARE_ALLOW_DOWNLOAD,
            self::SHARE_ALLOW_NEVER_EXPIRES => $this->defaultBool() ? '1' : '0',

            self::ORGANIZATION_NAME,
            self::ORGANIZATION_LOGO_URL,
            self::SHARE_PORTAL_TITLE,
            self::BACKUP_SCHEDULE_TIME => $this->defaultString(),
        };
    }

    private function configInt(string $key, int $default): int
    {
        if (function_exists('app') && app()->bound('config')) {
            return max(1, (int) config($key, $default));
        }

        return $default;
    }

    private function configBool(string $key, bool $default): bool
    {
        if (function_exists('app') && app()->bound('config')) {
            return (bool) config($key, $default);
        }

        return $default;
    }

    private function configString(string $key, string $default): string
    {
        if (function_exists('app') && app()->bound('config')) {
            $value = config($key);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return $default;
    }

    private function configNullableString(string $key): ?string
    {
        if (function_exists('app') && app()->bound('config')) {
            $value = config($key);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
