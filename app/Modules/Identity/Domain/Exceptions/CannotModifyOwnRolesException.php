<?php

namespace App\Modules\Identity\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class CannotModifyOwnRolesException extends DomainException
{
    public function __construct(
        string $message = 'لا يمكنك تعديل أدوار حسابك الشخصي.',
        int $code = 409,
    ) {
        parent::__construct($message, $code);
    }
}
