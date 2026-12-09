<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class ArchiveObjectNotUploadedException extends DomainException
{
    public function __construct(string $message = 'الملف المحدد غير موجود على AWS S3 أو لم يكتمل رفعه بعد.')
    {
        parent::__construct($message, 422);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'ARCHIVE_OBJECT_NOT_UPLOADED',
        ];
    }
}
