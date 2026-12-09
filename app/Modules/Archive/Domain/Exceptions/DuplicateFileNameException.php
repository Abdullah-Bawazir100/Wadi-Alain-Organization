<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class DuplicateFileNameException extends DomainException
{
    public function __construct(string $fileName)
    {
        parent::__construct("يوجد ملف بنفس الاسم ({$fileName}) داخل هذا المجلد بالفعل.", 409);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'DUPLICATE_FILE_NAME',
        ];
    }
}
