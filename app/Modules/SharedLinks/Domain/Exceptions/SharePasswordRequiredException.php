<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class SharePasswordRequiredException extends DomainException
{
    public function __construct(string $message = 'هذا الرابط محمي بكلمة مرور. يرجى التحقق أولاً للمتابعة.')
    {
        parent::__construct($message, 423);
    }

    /**
     * @return array{code: string, requires_password: bool}
     */
    public function errors(): array
    {
        return [
            'code' => 'SHARE_PASSWORD_REQUIRED',
            'requires_password' => true,
        ];
    }
}
