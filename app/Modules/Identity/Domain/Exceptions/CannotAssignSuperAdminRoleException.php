<?php

namespace App\Modules\Identity\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class CannotAssignSuperAdminRoleException extends DomainException
{
    public function __construct(
        string $message = 'لا يملك حسابك صلاحية إسناد دور مدير النظام الأعلى.',
        int $code = 403,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array{code: string}
     */
    public function errors(): array
    {
        return [
            'code' => 'CANNOT_ASSIGN_SUPER_ADMIN_ROLE',
        ];
    }
}
