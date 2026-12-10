<?php

namespace App\Modules\RecycleBin\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class TrashedItemNotFoundException extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message, 404);
    }

    public static function folder(): self
    {
        return new self('المجلد المحدد غير موجود في سلة المحذوفات.');
    }

    public static function file(): self
    {
        return new self('الملف المحدد غير موجود في سلة المحذوفات.');
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'TRASHED_ITEM_NOT_FOUND',
        ];
    }
}
