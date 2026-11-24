<?php

namespace App\Modules\Users\Domain\Repositories;

use App\Models\User;
use App\Modules\Users\Application\DTOs\UserFilterDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User;

    public function findById(int $id): ?User;

    public function paginate(UserFilterDTO $filter): LengthAwarePaginator;

    public function deactivate(User $user): User;

    public function activate(User $user): User;
}
