<?php

namespace App\Modules\Departments\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class DepartmentHasActiveUsersException extends DomainException
{
    public function __construct(
        public readonly int $activeUsersCount,
    ) {
        parent::__construct(
            message: "هذا القسم يحتوي على {$activeUsersCount} موظف نشط. سيتم إيقاف القسم وإيقاف هؤلاء الموظفين في هذا القسم فقط دون التأثير على باقي الأقسام، يرجى التأكيد للمتابعة.",
            code: 409
        );
    }

    /**
     * @return array{code: string, requires_confirmation: bool, active_users_count: int}
     */
    public function errors(): array
    {
        return [
            'code' => 'DEPARTMENT_HAS_ACTIVE_USERS',
            'requires_confirmation' => true,
            'active_users_count' => $this->activeUsersCount,
        ];
    }
}
