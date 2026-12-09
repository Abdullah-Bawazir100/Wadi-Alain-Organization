<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class InvalidFileExtensionChangeException extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message, 422);
    }

    public static function cannotChangeExtension(string $expectedExtension): self
    {
        return new self("لا يمكن تغيير امتداد الملف الأصلي (.{$expectedExtension}).");
    }

    public static function blockedExtension(): self
    {
        return new self('امتداد الملف المحدد غير مسموح به لأسباب أمنية.');
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'INVALID_FILE_EXTENSION',
        ];
    }
}
