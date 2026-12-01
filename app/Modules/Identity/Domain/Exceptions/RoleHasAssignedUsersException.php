<?php

namespace App\Modules\Identity\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class RoleHasAssignedUsersException extends DomainException
{
    public function __construct(
        public readonly int $usersCount,
    ) {
        parent::__construct(
            message: "لا يمكن حذف هذا الدور لأنه مرتبط حالياً بـ {$usersCount} مستخدم.",
            code: 409,
        );
    }

    /**
     * @return array{code: string, users_count: int}
     */
    public function errors(): array
    {
        return [
            'code' => 'ROLE_HAS_ASSIGNED_USERS',
            'users_count' => $this->usersCount,
        ];
    }
}
