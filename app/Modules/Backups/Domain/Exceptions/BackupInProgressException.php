<?php

namespace App\Modules\Backups\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class BackupInProgressException extends DomainException
{
    public function __construct(
        string $message = 'توجد عملية نسخ احتياطي أو استعادة جارية حالياً. يرجى الانتظار حتى تكتمل.',
        int $code = 409,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'BACKUP_IN_PROGRESS'];
    }
}
