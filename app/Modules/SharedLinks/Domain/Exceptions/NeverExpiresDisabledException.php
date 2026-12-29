<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class NeverExpiresDisabledException extends DomainException
{
    public function __construct(string $message = 'إنشاء روابط مشاركة مفتوحة المدة معطّل حالياً من إعدادات النظام.')
    {
        parent::__construct($message, 403);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'SHARE_NEVER_EXPIRES_DISABLED'];
    }
}
