<?php

namespace App\Modules\Users\Application\Actions;

use App\Modules\Users\Application\DTOs\CreatedUserResultDTO;
use App\Modules\Users\Application\DTOs\CreateUserDTO;
use App\Modules\Users\Application\Services\DefaultPasswordGenerator;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;

class CreateUserAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly DefaultPasswordGenerator $passwordGenerator,
    ) {}

    public function execute(CreateUserDTO $dto): CreatedUserResultDTO
    {
        $temporaryPassword = $this->passwordGenerator->generate();
        $user = $this->userRepository->create($dto->toArray($temporaryPassword), $dto->departmentIds);

        return new CreatedUserResultDTO(
            user: $user,
            temporaryPassword: $temporaryPassword,
        );
    }
}
