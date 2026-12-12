<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class ShareDownloadDisabledException extends DomainException
{
    public function __construct(string $message = 'تم تعطيل تنزيل الملفات على رابط المشاركة هذا.')
    {
        parent::__construct($message, 403);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'SHARE_DOWNLOAD_DISABLED'];
    }
}
