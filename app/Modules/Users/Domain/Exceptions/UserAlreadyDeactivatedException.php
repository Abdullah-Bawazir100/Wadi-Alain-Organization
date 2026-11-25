<?php

namespace App\Modules\Users\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class UserAlreadyDeactivatedException extends DomainException
{
    public function __construct(
        string $message = 'المستخدم موقف بالفعل.',
        int $code = 409
    ) {
        parent::__construct($message, $code);
    }
}
