<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class TooManyLoginAttemptsException extends DomainException
{
    public function __construct(
        public readonly int $retryAfterSeconds,
    ) {
        $waitText = $retryAfterSeconds >= 60
            ? ceil($retryAfterSeconds / 60).' دقيقة'
            : "{$retryAfterSeconds} ثانية";

        parent::__construct(
            message: "تم إقفال تسجيل الدخول مؤقتاً بسبب تكرار المحاولات الخاطئة. يرجى المحاولة بعد {$waitText}.",
            code: 429
        );
    }

    /**
     * @return array{code: string, retry_after_seconds: int}
     */
    public function errors(): array
    {
        return [
            'code' => 'TOO_MANY_LOGIN_ATTEMPTS',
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
