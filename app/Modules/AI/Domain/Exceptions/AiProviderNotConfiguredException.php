<?php

namespace App\Modules\AI\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class AiProviderNotConfiguredException extends DomainException
{
    public function __construct(
        private readonly string $provider,
    ) {
        parent::__construct(
            message: "مزود الذكاء الاصطناعي ({$provider}) غير مهيأ حاليًا. يرجى إضافة مفتاح API في إعدادات البيئة.",
            code: 503,
        );
    }

    public function errors(): mixed
    {
        return [
            'code' => 'AI_PROVIDER_NOT_CONFIGURED',
            'provider' => $this->provider,
        ];
    }
}
