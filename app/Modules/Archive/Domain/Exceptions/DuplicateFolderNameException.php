<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class DuplicateFolderNameException extends DomainException
{
    public function __construct(string $folderName)
    {
        parent::__construct(
            message: "يوجد مجلد بنفس الاسم ({$folderName}) داخل نفس المستوى بالفعل.",
            code: 409,
        );
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'DUPLICATE_FOLDER_NAME',
        ];
    }
}
