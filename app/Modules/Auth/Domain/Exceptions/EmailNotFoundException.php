<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class EmailNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'البريد الإلكتروني غير مسجل في النظام.',
        int $code = 422,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string, email: list<string>}
     */
    public function errors(): array
    {
        return [
            'code' => 'EMAIL_NOT_FOUND',
            'email' => [$this->getMessage()],
        ];
    }
}
