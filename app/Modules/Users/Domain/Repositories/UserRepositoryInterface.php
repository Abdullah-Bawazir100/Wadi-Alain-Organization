<?php

namespace App\Modules\Users\Domain\Repositories;

use App\Models\User;
use App\Modules\Users\Application\DTOs\UserFilterDTO;
use App\Modules\Users\Application\DTOs\UserStatsDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $departmentIds
     */
    public function create(array $data, array $departmentIds = []): User;

    public function findById(int $id): ?User;

    public function paginate(UserFilterDTO $filter): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>|null  $departmentIds
     */
    public function update(User $user, array $data, ?array $departmentIds = null): User;

    public function deactivate(User $user): User;

    public function activate(User $user): User;

    public function getStats(): UserStatsDTO;
}
