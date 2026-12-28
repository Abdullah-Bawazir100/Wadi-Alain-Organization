<?php

namespace App\Modules\Backups\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class BackupUnchangedException extends DomainException
{
    public function __construct(
        public readonly ?string $lastBackupAt = null,
        string $message = 'لا توجد تغييرات جديدة منذ آخر نسخة احتياطية؛ النسختان متطابقتان. هل تريد إنشاء نسخة جديدة على أي حال؟',
        int $code = 409,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string, requires_confirmation: bool, last_backup_at: string|null}
     */
    public function errors(): array
    {
        return [
            'code' => 'BACKUP_UNCHANGED',
            'requires_confirmation' => true,
            'last_backup_at' => $this->lastBackupAt,
        ];
    }
}
