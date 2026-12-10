<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class ProtectedArchiveFolderException extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message, 409);
    }

    public static function rootFolder(): self
    {
        return new self('لا يمكن نقل المجلد الرئيسي للأرشيف.');
    }

    public static function departmentFolder(string $folderName): self
    {
        return new self("لا يمكن نقل المجلد الرئيسي الخاص بالقسم ({$folderName}).");
    }

    public static function cannotUpdateRootFolder(): self
    {
        return new self('لا يمكن تعديل المجلد الرئيسي للأرشيف.');
    }

    public static function cannotUpdateDepartmentFolder(string $folderName): self
    {
        return new self("لا يمكن تعديل المجلد الرئيسي الخاص بالقسم ({$folderName}) مباشرة.");
    }

    public static function cannotDeleteRootFolder(): self
    {
        return new self('لا يمكن حذف المجلد الرئيسي للأرشيف.');
    }

    public static function cannotDeleteDepartmentFolder(string $folderName): self
    {
        return new self("لا يمكن حذف المجلد الرئيسي الخاص بالقسم ({$folderName}).");
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'PROTECTED_ARCHIVE_FOLDER',
        ];
    }
}
