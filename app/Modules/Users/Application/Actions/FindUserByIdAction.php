<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\User;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;

class FindUserByIdAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    /**
     * @throws UserNotFoundException
     */
    public function execute(int $id): User
    {
        $user = $this->userRepository->findById($id);

        if (! $user) {
            throw new UserNotFoundException;
        }

        return $user;
    }
}
