<?php

namespace App\Modules\Identity\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class RoleNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'الدور غير موجود.',
        int $code = 404,
    ) {
        parent::__construct($message, $code);
    }
}
