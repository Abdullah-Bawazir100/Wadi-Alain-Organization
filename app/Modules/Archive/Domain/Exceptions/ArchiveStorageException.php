<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;
use Throwable;

class ArchiveStorageException extends DomainException
{
    public function __construct(
        string $message = 'تعذر الاتصال بخدمة التخزين السحابي للأرشيف حالياً.',
        int $code = 502,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'ARCHIVE_STORAGE_ERROR',
        ];
    }
}
