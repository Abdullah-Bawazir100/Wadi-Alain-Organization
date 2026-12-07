<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class OtpResendCooldownException extends DomainException
{
    public function __construct(
        public readonly int $retryAfterSeconds,
    ) {
        parent::__construct(
            message: "يرجى الانتظار {$retryAfterSeconds} ثانية قبل طلب إعادة إرسال الرمز.",
            code: 429,
        );
    }

    /**
     * @return array{code: string, retry_after_seconds: int}
     */
    public function errors(): array
    {
        return [
            'code' => 'OTP_RESEND_COOLDOWN',
            'retry_after_seconds' => $this->retryAfterSeconds,
        ];
    }

    /**
     * @return array<string, int>
     */
    public function headers(): array
    {
        return [
            'Retry-After' => $this->retryAfterSeconds,
        ];
    }
}
