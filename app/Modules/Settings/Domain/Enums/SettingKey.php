<?php

namespace App\Modules\Settings\Domain\Enums;

enum SettingKey: string
{
    case PASSWORD_MIN_LENGTH = 'password_min_length';
    case LOGIN_MAX_ATTEMPTS = 'login_max_attempts';
    case LOGIN_LOCKOUT_MINUTES = 'login_lockout_minutes';

    public function group(): string
    {
        return match ($this) {
            self::PASSWORD_MIN_LENGTH,
            self::LOGIN_MAX_ATTEMPTS,
            self::LOGIN_LOCKOUT_MINUTES => 'security',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::PASSWORD_MIN_LENGTH => 'الحد الأدنى لطول كلمة المرور',
            self::LOGIN_MAX_ATTEMPTS => 'عدد المحاولات الفاشلة لتسجيل الدخول',
            self::LOGIN_LOCKOUT_MINUTES => 'مدة إقفال تسجيل الدخول بالدقائق',
        };
    }

    public function defaultInt(): int
    {
        return match ($this) {
            self::PASSWORD_MIN_LENGTH => $this->configInt('auth.password_min_length', 8),
            self::LOGIN_MAX_ATTEMPTS => $this->configInt('auth.login_lockout.max_attempts', 5),
            self::LOGIN_LOCKOUT_MINUTES => $this->configInt('auth.login_lockout.decay_minutes', 15),
        };
    }

    private function configInt(string $key, int $default): int
    {
        if (function_exists('app') && app()->bound('config')) {
            return max(1, (int) config($key, $default));
        }

        return $default;
    }
}
