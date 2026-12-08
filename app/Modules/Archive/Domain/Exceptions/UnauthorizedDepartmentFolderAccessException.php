<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class UnauthorizedDepartmentFolderAccessException extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message, 403);
    }

    public static function cannotModifyOutsideOwnDepartment(): self
    {
        return new self('ليس لديك صلاحية تعديل أو نقل مجلد لا ينتمي إلى قسمك.');
    }

    public static function cannotMoveToTargetDepartment(): self
    {
        return new self('لا يمكنك نقل المجلد إلا داخل قسمك أو إلى المجلد الرئيسي للأرشيف.');
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'ARCHIVE_DEPARTMENT_FORBIDDEN',
        ];
    }
}
