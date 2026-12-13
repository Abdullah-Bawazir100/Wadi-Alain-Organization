<?php

namespace App\Modules\AI\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class ConversationNotFoundException extends DomainException
{
    public function __construct()
    {
        parent::__construct(
            message: 'المحادثة المطلوبة غير موجودة.',
            code: 404,
        );
    }

    public function errors(): mixed
    {
        return [
            'code' => 'CONVERSATION_NOT_FOUND',
        ];
    }
}
