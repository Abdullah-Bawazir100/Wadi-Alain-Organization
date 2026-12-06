<?php

namespace App\Modules\Users\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class UserNotInDepartmentException extends DomainException
{
    public function __construct(
        string $message = 'المستخدم غير مرتبط بهذا القسم.',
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
            'code' => 'USER_NOT_IN_DEPARTMENT',
        ];
    }
}
