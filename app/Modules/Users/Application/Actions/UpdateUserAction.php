<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\User;
use App\Modules\Users\Application\DTOs\UpdateUserDTO;
use App\Modules\Users\Domain\Exceptions\CannotChangeOwnStatusException;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;

class UpdateUserAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    /**
     * @throws UserNotFoundException
     * @throws CannotChangeOwnStatusException
     */
    public function execute(
        int $id,
        UpdateUserDTO $dto,
        ?int $actorId = null,
        bool $attemptedStatusChange = false,
    ): User {
        $user = $this->userRepository->findById($id);

        if (! $user) {
            throw new UserNotFoundException;
        }

        if ($attemptedStatusChange && $actorId !== null && $user->id === $actorId) {
            throw new CannotChangeOwnStatusException;
        }

        return $this->userRepository->update($user, $dto->toArray(), $dto->departmentIds);
    }
}
