<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Exceptions\CannotModifyOwnRolesException;
use App\Modules\Users\Application\DTOs\UpdateUserDTO;
use App\Modules\Users\Domain\Exceptions\CannotChangeOwnStatusException;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Throwable;

class UpdateUserAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly FileStorageInterface $fileStorage,
    ) {}

    /**
     * @throws UserNotFoundException
     * @throws CannotChangeOwnStatusException
     * @throws CannotModifyOwnRolesException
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

        if ($dto->roleIds !== null && $actorId !== null && $user->id === $actorId) {
            throw new CannotModifyOwnRolesException;
        }

        $oldImagePath = $user->image;
        $newImagePath = null;
        $payload = $dto->toArray();

        if ($dto->image !== null) {
            $newImagePath = $this->fileStorage->store($dto->image, 'users/images');
            $payload['image'] = $newImagePath;
        } elseif ($dto->removeImage) {
            $payload['image'] = null;
        }

        try {
            $updatedUser = $this->userRepository->update($user, $payload, $dto->departmentIds, $dto->roleIds);
        } catch (Throwable $exception) {
            if ($newImagePath !== null) {
                $this->fileStorage->delete($newImagePath);
            }

            throw $exception;
        }

        if (
            ($newImagePath !== null || $dto->removeImage)
            && is_string($oldImagePath)
            && $oldImagePath !== ''
            && $oldImagePath !== $newImagePath
        ) {
            $this->fileStorage->delete($oldImagePath);
        }

        return $updatedUser;
    }
}
