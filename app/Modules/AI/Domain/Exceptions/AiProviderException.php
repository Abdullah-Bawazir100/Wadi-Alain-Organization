<?php

namespace App\Modules\AI\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;
use Throwable;

class AiProviderException extends DomainException
{
    public function __construct(
        string $message = 'تعذر الاتصال بمزود الذكاء الاصطناعي حاليًا. يرجى المحاولة لاحقًا.',
        int $code = 502,
        private readonly string $errorCode = 'AI_PROVIDER_ERROR',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function errors(): mixed
    {
        return [
            'code' => $this->errorCode,
        ];
    }
}
