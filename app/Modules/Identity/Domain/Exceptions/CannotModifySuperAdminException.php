<?php

namespace App\Modules\Identity\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class CannotModifySuperAdminException extends DomainException
{
    public function __construct(
        string $message = 'لا يمكنك تعديل أو إيقاف حساب مدير النظام الأعلى.',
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
            'code' => 'CANNOT_MODIFY_SUPER_ADMIN',
        ];
    }
}
