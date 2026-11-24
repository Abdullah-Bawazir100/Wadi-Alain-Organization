<?php

namespace App\Modules\Users\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class CannotChangeOwnStatusException extends DomainException
{
    public function __construct(
        string $message = 'لا يمكنك تغيير حالة حسابك الشخصي (تفعيل أو إيقاف).',
        int $code = 409
    ) {
        parent::__construct($message, $code);
    }
}
