<?php

namespace App\Modules\SharedLinks\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class ShareOutOfScopeException extends DomainException
{
    private function __construct(string $message, string $code)
    {
        parent::__construct($message, 403);
        $this->errorCode = $code;
    }

    private string $errorCode;

    public static function resourceOutOfShareScope(): self
    {
        return new self(
            'العنصر المطلوب يقع خارج نطاق رابط المشاركة الحالي.',
            'SHARE_OUT_OF_SCOPE',
        );
    }

    public static function unauthorizedShareManagement(): self
    {
        return new self(
            'ليس لديك صلاحية لإدارة أو عرض رابط المشاركة هذا.',
            'UNAUTHORIZED_SHARE_MANAGEMENT',
        );
    }

    public static function viewDisabled(?string $message = null): self
    {
        return new self(
            $message ?? 'استعراض المحتويات معطّل على رابط المشاركة هذا.',
            'SHARE_VIEW_DISABLED',
        );
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return ['code' => $this->errorCode];
    }
}
