<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class PasswordProtectionDisabledException extends DomainException
{
    public function __construct(string $message = 'حماية روابط المشاركة بكلمة مرور معطّلة حالياً من إعدادات النظام.')
    {
        parent::__construct($message, 403);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'SHARE_PASSWORD_PROTECTION_DISABLED'];
    }
}
