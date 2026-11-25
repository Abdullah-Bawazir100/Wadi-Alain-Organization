<?php

namespace App\Modules\Users\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class UserDepartmentInactiveException extends DomainException
{
    public function __construct(
        public readonly int $departmentId,
        public readonly string $departmentName,
    ) {
        parent::__construct(
            message: "لا يمكن تفعيل المستخدم لأن القسم التابع له ({$departmentName}) موقف حالياً. يرجى تفعيل القسم أولاً أو نقل المستخدم إلى قسم نشط.",
            code: 409
        );
    }

    /**
     * @return array{code: string, department_id: int, department_name: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'USER_DEPARTMENT_INACTIVE',
            'department_id' => $this->departmentId,
            'department_name' => $this->departmentName,
        ];
    }
}
