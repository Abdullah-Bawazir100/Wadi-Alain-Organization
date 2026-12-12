<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class SharedResourceUnavailableException extends DomainException
{
    public function __construct(string $message = 'المورد المرتبط برابط المشاركة لم يعد متوفراً أو تم حذفه.')
    {
        parent::__construct($message, 410);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'SHARED_RESOURCE_UNAVAILABLE'];
    }
}
