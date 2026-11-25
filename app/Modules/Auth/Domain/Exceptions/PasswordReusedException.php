<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class PasswordReusedException extends DomainException
{
    public function __construct(
        string $message = 'كلمة المرور الجديدة يجب أن تختلف عن كلمة المرور الحالية.',
        int $code = 422
    ) {
        parent::__construct($message, $code);
    }
}
