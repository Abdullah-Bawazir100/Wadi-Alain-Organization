<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class InvalidCurrentPasswordException extends DomainException
{
    public function __construct(
        string $message = 'كلمة المرور الحالية غير صحيحة.',
        int $code = 422
    ) {
        parent::__construct($message, $code);
    }
}
