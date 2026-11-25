<?php

namespace App\Modules\Departments\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class DepartmentNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'القسم غير موجود.',
        int $code = 404
    ) {
        parent::__construct($message, $code);
    }
}
