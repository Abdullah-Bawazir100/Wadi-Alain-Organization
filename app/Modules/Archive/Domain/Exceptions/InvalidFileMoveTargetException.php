<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class InvalidFileMoveTargetException extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message, 422);
    }

    public static function alreadyInSameFolder(string $fileName): self
    {
        return new self("الملف ({$fileName}) موجود بالفعل في نفس المجلد الهدف.");
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'INVALID_FILE_MOVE_TARGET',
        ];
    }
}
