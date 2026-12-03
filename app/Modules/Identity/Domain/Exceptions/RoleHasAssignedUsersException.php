<?php

namespace App\Modules\Identity\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class RoleHasAssignedUsersException extends DomainException
{
    public function __construct(
        public readonly int $usersCount,
    ) {
        parent::__construct(
            message: "هذا الدور مرتبط حالياً بـ {$usersCount} مستخدم. سيتم حذف الدور وفك ارتباطه عن هؤلاء المستخدمين، يرجى التأكيد للمتابعة.",
            code: 409,
        );
    }

    /**
     * @return array{code: string, requires_confirmation: bool, users_count: int}
     */
    public function errors(): array
    {
        return [
            'code' => 'ROLE_HAS_ASSIGNED_USERS',
            'requires_confirmation' => true,
            'users_count' => $this->usersCount,
        ];
    }
}
