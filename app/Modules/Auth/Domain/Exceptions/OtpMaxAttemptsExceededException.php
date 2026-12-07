<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class OtpMaxAttemptsExceededException extends DomainException
{
    public function __construct(
        string $message = 'تم تجاوز الحد الأقصى لمحاولات إدخال رمز التحقق. يرجى طلب إرسال رمز جديد.',
        int $code = 429,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'OTP_MAX_ATTEMPTS',
        ];
    }
}
