<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class FileOperationConflictException extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message, 409);
    }

    public static function inFlightUpload(string $fileName): self
    {
        return new self("لا يمكن تعديل أو نقل الملف ({$fileName}) حالياً لأنه قيد الرفع.");
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'FILE_IN_FLIGHT_UPLOAD',
        ];
    }
}
