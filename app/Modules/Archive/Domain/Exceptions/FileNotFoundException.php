<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class FileNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'الملف المطلوب غير موجود.',
        int $code = 404,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'FILE_NOT_FOUND',
        ];
    }
}
