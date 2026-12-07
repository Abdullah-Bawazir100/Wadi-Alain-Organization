<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class InvalidOtpException extends DomainException
{
    public function __construct(
        public readonly ?int $remainingAttempts = null,
        string $message = 'رمز التحقق غير صحيح.',
        int $code = 422,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array<string, int|string>
     */
    public function errors(): array
    {
        $errors = [
            'code' => 'OTP_INVALID',
        ];

        if ($this->remainingAttempts !== null) {
            $errors['remaining_attempts'] = $this->remainingAttempts;
        }

        return $errors;
    }
}
