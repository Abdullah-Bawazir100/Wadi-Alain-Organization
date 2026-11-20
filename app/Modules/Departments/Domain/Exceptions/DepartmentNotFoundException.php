<?php

namespace App\Modules\Departments\Domain\Exceptions;

use Exception;

class DepartmentNotFoundException extends Exception
{
    public function __construct(
        string $message = 'القسم غير موجود.',
        int $code = 404
    )
    {
        parent::__construct($message , $code);
    }
}
