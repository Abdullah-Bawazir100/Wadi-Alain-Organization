<?php

namespace App\Modules\Identity\Application\DTOs;

final readonly class DeleteRoleResultDTO
{
    public function __construct(
        public int $roleId,
        public string $roleName,
        public int $detachedUsersCount = 0,
    ) {}
}
