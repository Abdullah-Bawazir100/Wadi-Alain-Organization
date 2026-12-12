<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class ProtectedShareTargetException extends DomainException
{
    public function __construct(string $message = 'لا يمكن مشاركة المجلد الجذر الأعلى للأرشيف لحماية خصوصية جميع الأقسام.')
    {
        parent::__construct($message, 403);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'PROTECTED_ARCHIVE_ROOT_SHARE'];
    }
}
