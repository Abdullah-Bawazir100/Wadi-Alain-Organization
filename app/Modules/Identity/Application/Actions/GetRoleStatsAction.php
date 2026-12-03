<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\RoleStatsDTO;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;

class GetRoleStatsAction
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ) {}

    public function execute(): RoleStatsDTO
    {
        return $this->roleRepository->getStats();
    }
}
