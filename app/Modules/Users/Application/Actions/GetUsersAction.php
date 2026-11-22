<?php

namespace App\Modules\Users\Application\Actions;

use App\Modules\Users\Application\DTOs\UserFilterDTO;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetUsersAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(UserFilterDTO $filter): LengthAwarePaginator
    {
        return $this->userRepository->paginate($filter);
    }
}
