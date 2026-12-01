<?php

namespace App\Modules\Users\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class UserImageNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'صورة المستخدم غير موجودة.',
        int $code = 404,
    ) {
        parent::__construct($message, $code);
    }
}
