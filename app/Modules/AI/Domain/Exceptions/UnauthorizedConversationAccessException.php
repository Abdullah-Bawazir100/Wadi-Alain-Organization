<?php

namespace App\Modules\AI\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class UnauthorizedConversationAccessException extends DomainException
{
    public function __construct()
    {
        parent::__construct(
            message: 'ليس لديك الصلاحية للوصول إلى هذه المحادثة.',
            code: 403,
        );
    }

    public function errors(): mixed
    {
        return [
            'code' => 'CONVERSATION_ACCESS_DENIED',
        ];
    }
}
