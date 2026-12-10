<?php

namespace App\Modules\RecycleBin\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class RestoreConflictException extends DomainException
{
    /**
     * @var array{code: string}
     */
    private array $errorPayload;

    private function __construct(string $message, string $code)
    {
        parent::__construct($message, 409);
        $this->errorPayload = ['code' => $code];
    }

    public static function duplicateFolderName(string $name): self
    {
        return new self(
            "يوجد مجلد نشط بنفس الاسم ({$name}) في المسار الأصلي بالفعل.",
            'DUPLICATE_FOLDER_NAME',
        );
    }

    public static function duplicateFileName(string $name): self
    {
        return new self(
            "يوجد ملف نشط بنفس الاسم ({$name}) في المسار الأصلي بالفعل.",
            'DUPLICATE_FILE_NAME',
        );
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return $this->errorPayload;
    }
}
