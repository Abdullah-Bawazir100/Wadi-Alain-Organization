<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class InvalidArchiveStorageKeyException extends DomainException
{
    public function __construct(string $message = 'مفتاح التخزين storage_key لا ينتمي إلى مسار المجلد المحدد.')
    {
        parent::__construct($message, 422);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'INVALID_ARCHIVE_STORAGE_KEY',
        ];
    }
}
