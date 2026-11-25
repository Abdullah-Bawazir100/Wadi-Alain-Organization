<?php

namespace App\Modules\Users\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class UserAttachmentNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'المرفق غير موجود.',
        int $code = 404
    ) {
        parent::__construct($message, $code);
    }
}
