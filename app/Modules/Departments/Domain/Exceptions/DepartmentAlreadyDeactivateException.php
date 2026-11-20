<?php

namespace App\Modules\Departments\Domain\Exceptions;

use Exception;

class DepartmentAlreadyDeactivateException extends Exception
{
    public function __construct(
        string $message = 'القسم موقف بالفعل.',
        int $code = 404
    )
    {
        parent::__construct($message , $code);
    }
}
