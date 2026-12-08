<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class FolderNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'المجلد المطلوب غير موجود.',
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
            'code' => 'FOLDER_NOT_FOUND',
        ];
    }
}
