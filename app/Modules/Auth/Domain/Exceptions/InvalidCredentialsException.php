<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class InvalidCredentialsException extends DomainException
{
    public function __construct(
        string $message = 'بيانات الدخول غير صحيحة.',
        int $code = 401,
        private readonly ?int $remainingAttempts = null,
    ) {
        parent::__construct($message, $code);
    }

    public function errors(): mixed
    {
        if ($this->remainingAttempts === null) {
            return null;
        }

        return [
            'remaining_attempts' => $this->remainingAttempts,
        ];
    }
}
