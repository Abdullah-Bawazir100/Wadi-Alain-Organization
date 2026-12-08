<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class FolderHasPendingUploadsException extends DomainException
{
    public function __construct(
        string $message = 'لا يمكن نقل المجلد حالياً لوجود ملفات قيد الرفع بداخله. يرجى الانتظار حتى يكتمل رفعها.',
        int $code = 409,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'FOLDER_HAS_PENDING_UPLOADS',
        ];
    }
}
