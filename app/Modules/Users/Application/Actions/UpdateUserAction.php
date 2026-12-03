<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Exceptions\CannotAssignSuperAdminRoleException;
use App\Modules\Identity\Domain\Exceptions\CannotModifyOwnRolesException;
use App\Modules\Identity\Domain\Exceptions\CannotModifySuperAdminException;
use App\Modules\Identity\Domain\Exceptions\LastSuperAdminException;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;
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
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    /**
     * @throws UserNotFoundException
     * @throws CannotChangeOwnStatusException
     * @throws CannotModifyOwnRolesException
     * @throws CannotModifySuperAdminException
     * @throws CannotAssignSuperAdminRoleException
     * @throws LastSuperAdminException
     */
    public function execute(
        int $id,
        UpdateUserDTO $dto,
        ?int $actorId = null,
        bool $attemptedStatusChange = false,
        ?User $actor = null,
    ): User {
        $effectiveActorId = $actor?->id ?? $actorId;
        $user = $this->userRepository->findById($id);

        if (! $user) {
            throw new UserNotFoundException;
        }

        if ($attemptedStatusChange && $effectiveActorId !== null && $user->id === $effectiveActorId) {
            throw new CannotChangeOwnStatusException;
        }

        if ($dto->roleIds !== null && $effectiveActorId !== null && $user->id === $effectiveActorId) {
            throw new CannotModifyOwnRolesException;
        }

        $this->superAdminGuard->assertCanModifyUser($actor, $user);

        if ($dto->roleIds !== null) {
            $this->superAdminGuard->assertCanAssignRoles($actor, $dto->roleIds);
            $this->superAdminGuard->assertNotRemovingLastActiveSuperAdmin($user, nextRoleIds: $dto->roleIds);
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
