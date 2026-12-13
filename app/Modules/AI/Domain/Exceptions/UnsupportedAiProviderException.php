<?php

namespace App\Modules\AI\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class UnsupportedAiProviderException extends DomainException
{
    public function __construct(string $provider)
    {
        parent::__construct(
            message: "مزود الذكاء الاصطناعي ({$provider}) غير مدعوم.",
            code: 422,
        );
    }

    public function errors(): mixed
    {
        return [
            'code' => 'UNSUPPORTED_AI_PROVIDER',
        ];
    }
}
