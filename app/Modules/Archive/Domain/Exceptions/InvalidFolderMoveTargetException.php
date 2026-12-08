<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class InvalidFolderMoveTargetException extends DomainException
{
    public function __construct(
        string $message = 'وجهة نقل المجلد غير صالحة.',
        int $code = 422,
    ) {
        parent::__construct($message, $code);
    }

    public static function intoSelfOrDescendant(): self
    {
        return new self('لا يمكن نقل المجلد إلى نفسه أو إلى أحد المجلدات الفرعية التابعة له.');
    }

    public static function alreadyInSameParent(): self
    {
        return new self('المجلد موجود بالفعل داخل نفس المجلد الهدف.');
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'INVALID_FOLDER_MOVE_TARGET',
        ];
    }
}
