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

    public static function cannotAccessFolder(): self
    {
        return new self('ليس لديك صلاحية الوصول إلى هذا المجلد لأنه لا ينتمي إلى قسمك أو أن القسم الذي تعمل فيه غير نشط.');
    }

    public static function cannotAccessFile(): self
    {
        return new self('ليس لديك صلاحية الوصول إلى هذا الملف لأنه لا ينتمي إلى قسمك.');
    }

    public static function cannotModifyFileOutsideOwnDepartment(): self
    {
        return new self('ليس لديك صلاحية تعديل أو نقل ملف لا ينتمي إلى قسمك.');
    }

    public static function cannotMoveFileToTargetDepartment(): self
    {
        return new self('لا يمكنك نقل الملف إلا داخل قسمك النشط أو إلى المجلدات العامة والمجلد الرئيسي للأرشيف.');
    }

    public static function cannotDeleteOutsideOwnDepartment(): self
    {
        return new self('ليس لديك صلاحية حذف مجلد لا ينتمي إلى قسمك.');
    }

    public static function cannotDeleteFileOutsideOwnDepartment(): self
    {
        return new self('ليس لديك صلاحية حذف ملف لا ينتمي إلى قسمك.');
    }

    public static function cannotAccessTrashOutsideOwnDepartment(): self
    {
        return new self('ليس لديك صلاحية الوصول أو إدارة عنصر محذوف لا ينتمي إلى قسمك.');
    }

    public static function cannotCreateInDepartment(): self
    {
        return new self('لا يمكنك إنشاء مجلد تابع لقسم لا تنتمي إليه.');
    }

    public static function cannotMoveToTargetDepartment(): self
    {
        return new self('لا يمكنك نقل المجلد إلا داخل قسمك النشط أو إلى المجلدات العامة والمجلد الرئيسي للأرشيف.');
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
