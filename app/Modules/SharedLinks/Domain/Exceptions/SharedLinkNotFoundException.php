<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class SharedLinkNotFoundException extends DomainException
{
    public function __construct(string $message = 'رابط المشاركة غير موجود أو غير صالح.')
    {
        parent::__construct($message, 404);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'SHARED_LINK_NOT_FOUND'];
    }
}
