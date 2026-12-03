<?php

namespace App\Modules\Identity\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class DepartmentScopeForbiddenException extends DomainException
{
    public function __construct(
        string $message,
        private readonly string $errorCode = 'DEPARTMENT_SCOPE_FORBIDDEN',
        int $code = 403,
    ) {
        parent::__construct($message, $code);
    }

    public static function noDepartmentAssigned(): self
    {
        return new self(
            message: 'لا يمكنك عرض هذه البيانات لأن حسابك غير مرتبط بأي قسم حالياً، يرجى التواصل مع الإدارة لإضافتك إلى قسم.',
            errorCode: 'NO_DEPARTMENT_ASSIGNED',
            code: 403,
        );
    }

    public static function outsideDepartmentScope(string $resourceLabel = 'هذه البيانات'): self
    {
        return new self(
            message: "ليس لديك صلاحية عرض {$resourceLabel} لأنها خارج نطاق أقسامك.",
            errorCode: 'DEPARTMENT_SCOPE_FORBIDDEN',
            code: 403,
        );
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => $this->errorCode,
        ];
    }
}
