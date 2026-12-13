<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class InvalidSharePasswordException extends DomainException
{
    public function __construct(string $message = 'كلمة المرور غير صحيحة.')
    {
        parent::__construct($message, 422);
    }

    /**
     * @return array{code: string, password: list<string>}
     */
    public function errors(): array
    {
        return [
            'code' => 'INVALID_SHARE_PASSWORD',
            'password' => ['كلمة المرور غير صحيحة.'],
        ];
    }
}
