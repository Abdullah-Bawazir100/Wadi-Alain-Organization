<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class ExpiredOtpException extends DomainException
{
    public function __construct(
        string $message = 'انتهت صلاحية رمز التحقق. يرجى طلب إرسال رمز جديد.',
        int $code = 422,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'OTP_EXPIRED',
        ];
    }
}
