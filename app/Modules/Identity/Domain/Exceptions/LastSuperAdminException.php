<?php

namespace App\Modules\Identity\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class LastSuperAdminException extends DomainException
{
    public function __construct(
        string $message = 'لا يمكن إيقاف أو سحب الصلاحية من آخر مدير نظام أعلى نشط في النظام.',
        int $code = 409,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'LAST_SUPER_ADMIN',
        ];
    }
}
