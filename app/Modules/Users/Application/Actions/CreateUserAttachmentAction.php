<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\UserAttachment;
use App\Modules\Users\Application\DTOs\CreateUserAttachmentDTO;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserAttachmentRepositoryInterface;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Throwable;

class CreateUserAttachmentAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly UserAttachmentRepositoryInterface $attachmentRepository,
        private readonly FileStorageInterface $fileStorage,
    ) {}

    public function execute(CreateUserAttachmentDTO $dto): UserAttachment
    {
        if ($this->userRepository->findById($dto->userId) === null) {
            throw new UserNotFoundException;
        }

        $storedPath = $this->fileStorage->store($dto->file, "users/{$dto->userId}/attachments");

        try {
            return $this->attachmentRepository->create([
                'user_id' => $dto->userId,
                'name' => $dto->name,
                'file_path' => $storedPath,
                'uploaded_by' => $dto->uploadedBy,
            ]);
        } catch (Throwable $exception) {
            $this->fileStorage->delete($storedPath);

            throw $exception;
        }
    }
}
