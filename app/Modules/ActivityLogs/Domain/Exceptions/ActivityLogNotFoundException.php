<?php

namespace App\Modules\ActivityLogs\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class ActivityLogNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'سجل النشاط غير موجود.',
        int $code = 404
    ) {
        parent::__construct($message, $code);
    }
}
