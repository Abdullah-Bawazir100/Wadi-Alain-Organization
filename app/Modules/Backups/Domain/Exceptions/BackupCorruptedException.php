<?php

namespace App\Modules\Backups\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class BackupCorruptedException extends DomainException
{
    public function __construct(
        string $message = 'ملف النسخة الاحتياطية غير مكتمل أو تالف.',
        int $code = 422,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'BACKUP_CORRUPTED'];
    }
}
