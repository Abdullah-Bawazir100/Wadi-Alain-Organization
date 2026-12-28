<?php

namespace App\Modules\Backups\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class BackupNotFoundException extends DomainException
{
    public function __construct(
        string $message = 'لا توجد نسخة احتياطية صالحة للاستعادة حالياً.',
        int $code = 404,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => 'BACKUP_NOT_FOUND'];
    }
}
