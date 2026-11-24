<?php

namespace App\Modules\Departments\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class CannotDeactivateOwnDepartmentException extends DomainException
{
    public function __construct(
        string $message = 'لا يمكنك إيقاف قسم تنتمي إليه لأن ذلك سيؤدي لإيقاف حسابك الشخصي.',
        int $code = 409
    ) {
        parent::__construct($message, $code);
    }
}
