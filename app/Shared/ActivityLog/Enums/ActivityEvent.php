<?php

namespace App\Shared\ActivityLog\Enums;

enum ActivityEvent: string
{
    case CREATED = 'created';
    case UPDATED = 'updated';
    case DELETED = 'deleted';
    case ACTIVATED = 'activated';
    case DEACTIVATED = 'deactivated';
    case RESTORED = 'restored';
    case ARCHIVED = 'archived';
    case LOGGED_IN = 'logged_in';
    case LOGGED_OUT = 'logged_out';
    case PASSWORD_CHANGED = 'password_changed';
    case LOGIN_LOCKED = 'login_locked';

    public function label(): string
    {
        return match ($this) {
            self::CREATED => 'إنشاء',
            self::UPDATED => 'تحديث',
            self::DELETED => 'حذف',
            self::ACTIVATED => 'تفعيل',
            self::DEACTIVATED => 'إيقاف',
            self::RESTORED => 'استعادة',
            self::ARCHIVED => 'أرشفة',
            self::LOGGED_IN => 'تسجيل دخول',
            self::LOGGED_OUT => 'تسجيل خروج',
            self::PASSWORD_CHANGED => 'تغيير كلمة المرور',
            self::LOGIN_LOCKED => 'إقفال تسجيل الدخول',
        };
    }

    public static function labelFor(?string $event): ?string
    {
        if ($event === null) {
            return null;
        }

        return self::tryFrom($event)?->label() ?? $event;
    }
}
