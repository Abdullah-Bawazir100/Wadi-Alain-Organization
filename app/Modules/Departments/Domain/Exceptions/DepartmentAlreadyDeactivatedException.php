<?php

namespace App\Modules\Departments\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class DepartmentAlreadyDeactivatedException extends DomainException
{
    public function __construct(
        string $message = 'القسم موقف بالفعل.',
        int $code = 409
    ) {
        parent::__construct($message, $code);
    }
}
