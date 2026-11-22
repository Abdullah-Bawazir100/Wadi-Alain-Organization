<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class AccountDeactivatedException extends DomainException
{
    public function __construct(
        string $message = 'الحساب موقف، يرجى التواصل مع الإدارة.',
        int $code = 403
    ) {
        parent::__construct($message, $code);
    }
}
