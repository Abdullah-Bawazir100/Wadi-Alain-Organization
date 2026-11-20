<?php

namespace App\Modules\ActivityLogs\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class InvalidActivityLogWeekException extends DomainException
{
    public function __construct(
        string $message = 'صيغة الأسبوع غير صحيحة. أرسل تاريخا مثل 2026-11-14 أو أسبوعا مثل 2026-W47.',
        int $code = 422
    ) {
        parent::__construct($message, $code);
    }
}
