<?php

namespace App\Modules\Departments\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class CannotDeactivateOwnDepartmentException extends DomainException
{
    public function __construct(
        string $message = 'لا يمكنك إيقاف قسم تعمل فيه.',
        int $code = 409
    ) {
        parent::__construct($message, $code);
    }
}
