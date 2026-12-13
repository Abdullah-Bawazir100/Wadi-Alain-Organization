<?php

namespace App\Shared\Mail\Exceptions;

use App\Shared\Exceptions\DomainException;
use Throwable;

class EmailDeliveryFailedException extends DomainException
{
    public function __construct(
        string $message = 'تعذر إرسال الرسالة عبر البريد الإلكتروني حالياً. يرجى المحاولة مرة أخرى.',
        int $code = 503,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'EMAIL_DELIVERY_FAILED',
        ];
    }
}
