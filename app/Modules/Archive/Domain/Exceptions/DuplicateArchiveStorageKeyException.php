<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class DuplicateArchiveStorageKeyException extends DomainException
{
    public function __construct(string $message = 'تم تسجيل هذا الملف مسبقاً في الأرشيف.')
    {
        parent::__construct($message, 409);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'DUPLICATE_ARCHIVE_STORAGE_KEY',
        ];
    }
}
