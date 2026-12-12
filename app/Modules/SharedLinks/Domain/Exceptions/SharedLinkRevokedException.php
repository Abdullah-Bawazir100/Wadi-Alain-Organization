<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class SharedLinkRevokedException extends DomainException
{
    public function __construct(string $message = 'تم إلغاء رابط المشاركة هذا من قبل الإدارة أو منشئ الرابط.')
    {
        parent::__construct($message, 410);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'SHARED_LINK_REVOKED'];
    }
}
