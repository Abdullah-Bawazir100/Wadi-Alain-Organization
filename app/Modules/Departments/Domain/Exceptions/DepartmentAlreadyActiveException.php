<?php

namespace App\Modules\Departments\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class DepartmentAlreadyActiveException extends DomainException
{
    public function __construct(
        string $message = 'القسم نشط بالفعل.',
        int $code = 409
    ) {
        parent::__construct($message, $code);
    }
}
