<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Domain\Exceptions\RoleNotFoundException;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use Spatie\Permission\Models\Role;

class FindRoleByIdAction
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ) {}

    /**
     * @throws RoleNotFoundException
     */
    public function execute(int $id): Role
    {
        $role = $this->roleRepository->findById($id);

        if (! $role) {
            throw new RoleNotFoundException;
        }

        return $role;
    }
}
