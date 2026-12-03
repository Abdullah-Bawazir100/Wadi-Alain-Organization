<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Exceptions\CannotAssignSuperAdminRoleException;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;
use App\Modules\Users\Application\DTOs\CreatedUserResultDTO;
use App\Modules\Users\Application\DTOs\CreateUserDTO;
use App\Modules\Users\Application\Services\DefaultPasswordGenerator;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Throwable;

class CreateUserAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly DefaultPasswordGenerator $passwordGenerator,
        private readonly FileStorageInterface $fileStorage,
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    /**
     * @throws CannotAssignSuperAdminRoleException
     */
    public function execute(CreateUserDTO $dto, ?User $actor = null): CreatedUserResultDTO
    {
        $this->superAdminGuard->assertCanAssignRoles($actor, $dto->roleIds);

        $temporaryPassword = $this->passwordGenerator->generate();
        $storedImagePath = $dto->image !== null
            ? $this->fileStorage->store($dto->image, 'users/images')
            : null;

        try {
            $user = $this->userRepository->create(
                $dto->toArray($temporaryPassword, $storedImagePath),
                $dto->departmentIds,
                $dto->roleIds,
            );
        } catch (Throwable $exception) {
            if ($storedImagePath !== null) {
                $this->fileStorage->delete($storedImagePath);
            }

            throw $exception;
        }

        return new CreatedUserResultDTO(
            user: $user,
            temporaryPassword: $temporaryPassword,
        );
    }
}
