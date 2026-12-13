<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class SharedLinkExpiredException extends DomainException
{
    public function __construct(string $message = 'انتهت صلاحية رابط المشاركة هذا ولم يعد متاحاً.')
    {
        parent::__construct($message, 410);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'SHARED_LINK_EXPIRED'];
    }
}
