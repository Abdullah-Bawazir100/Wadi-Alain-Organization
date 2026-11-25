<?php

namespace App\Modules\Users\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class UserNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'المستخدم غير موجود.',
        int $code = 404
    ) {
        parent::__construct($message, $code);
    }
}
