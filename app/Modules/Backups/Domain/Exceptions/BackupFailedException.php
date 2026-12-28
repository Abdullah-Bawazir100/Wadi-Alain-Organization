<?php

namespace App\Modules\Backups\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class BackupFailedException extends DomainException
{
    public function __construct(
        string $message = 'تعذّر إتمام عملية النسخ الاحتياطي أو الاستعادة.',
        int $code = 500,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'BACKUP_FAILED'];
    }
}
