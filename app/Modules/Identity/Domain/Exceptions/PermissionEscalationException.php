<?php

namespace App\Modules\Identity\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class PermissionEscalationException extends DomainException
{
    public function __construct(
        string $message = 'لا يمكنك منح صلاحيات لا تمتلكها أو تعديل/حذف دور مرتبط بحسابك.',
        int $code = 403,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'PERMISSION_ESCALATION_FORBIDDEN',
        ];
    }
}
