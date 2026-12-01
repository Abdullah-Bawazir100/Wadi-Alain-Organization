<?php

namespace App\Modules\Identity\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class ProtectedRoleException extends DomainException
{
    public function __construct(
        string $message = 'لا يمكن تعديل أو حذف دور النظام الأساسي.',
        int $code = 409,
    ) {
        parent::__construct($message, $code);
    }
}
