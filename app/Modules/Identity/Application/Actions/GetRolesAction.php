<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Application\DTOs\RoleFilterDTO;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetRolesAction
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ) {}

    public function execute(RoleFilterDTO $filter): LengthAwarePaginator
    {
        return $this->roleRepository->paginate($filter);
    }
}
