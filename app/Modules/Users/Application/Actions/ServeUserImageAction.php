<?php

namespace App\Modules\Users\Application\Actions;

use App\Modules\Users\Domain\Exceptions\UserImageNotFoundException;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServeUserImageAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly FileStorageInterface $fileStorage,
    ) {}

    /**
     * @throws UserNotFoundException
     * @throws UserImageNotFoundException
     */
    public function execute(int $userId): StreamedResponse
    {
        $user = $this->userRepository->findById($userId);

        if (! $user) {
            throw new UserNotFoundException;
        }

        if (! is_string($user->image) || $user->image === '' || ! $this->fileStorage->exists($user->image)) {
            throw new UserImageNotFoundException;
        }

        return $this->fileStorage->serve(
            path: $user->image,
            filename: $user->name,
            download: false,
        );
    }
}
