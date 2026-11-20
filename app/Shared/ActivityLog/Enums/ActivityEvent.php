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
        };
    }
}
