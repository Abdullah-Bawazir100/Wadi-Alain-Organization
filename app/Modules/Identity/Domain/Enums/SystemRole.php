<?php

namespace App\Modules\Identity\Domain\Enums;

enum SystemRole: string
{
    case SUPER_ADMIN = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'مدير النظام',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'يمتلك كافة الصلاحيات في النظام بشكل كامل.',
        };
    }
}
