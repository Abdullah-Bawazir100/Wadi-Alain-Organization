<?php

namespace App\Modules\Users\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class CannotDeactivateSelfException extends DomainException
{
    public function __construct(
        string $message = 'لا يمكنك إيقاف حسابك الشخصي.',
        int $code = 409
    ) {
        parent::__construct($message, $code);
    }
}
