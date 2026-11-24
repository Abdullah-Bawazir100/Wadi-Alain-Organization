<?php

namespace App\Modules\Users\Infrastructure\Repositories;

use App\Models\User;
use App\Modules\Users\Application\DTOs\UserFilterDTO;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class UserRepositoryImplementation implements UserRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User
    {
        return User::create($data)->load('department');
    }

    public function findById(int $id): ?User
    {
        return User::query()
            ->with('department')
            ->find($id);
    }

    public function paginate(UserFilterDTO $filter): LengthAwarePaginator
    {
        return User::query()
            ->with('department')
            ->when(
                $filter->status === UserFilterDTO::STATUS_ACTIVE,
                fn (Builder $query) => $query->where('is_active', true)
            )
            ->when(
                $filter->status === UserFilterDTO::STATUS_INACTIVE,
                fn (Builder $query) => $query->where('is_active', false)
            )
            ->when(
                $filter->departmentId !== null,
                fn (Builder $query) => $query->where('department_id', $filter->departmentId)
            )
            ->when(
                $filter->search !== null,
                function (Builder $query) use ($filter) {
                    $term = '%'.$filter->search.'%';

                    $query->where(function (Builder $subQuery) use ($term) {
                        $subQuery->where('name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('user_name', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    });
                }
            )
            ->latest('id')
            ->paginate($filter->perPage);
    }

    public function deactivate(User $user): User
    {
        $user->update(['is_active' => false]);
        $user->tokens()->delete();

        return $user->refresh()->load('department');
    }

    public function activate(User $user): User
    {
        $user->update(['is_active' => true]);

        return $user->refresh()->load('department');
    }
}
