<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\UserAttachment;
use App\Modules\Users\Application\DTOs\UpdateUserAttachmentDTO;
use App\Modules\Users\Domain\Repositories\UserAttachmentRepositoryInterface;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Throwable;

class UpdateUserAttachmentAction
{
    public function __construct(
        private readonly FindUserAttachmentAction $findUserAttachmentAction,
        private readonly UserAttachmentRepositoryInterface $attachmentRepository,
        private readonly FileStorageInterface $fileStorage,
    ) {}

    public function execute(int $userId, int $attachmentId, UpdateUserAttachmentDTO $dto): UserAttachment
    {
        $attachment = $this->findUserAttachmentAction->execute($userId, $attachmentId);
        $oldFilePath = $attachment->file_path;
        $newFilePath = null;
        $payload = [];

        if ($dto->name !== null) {
            $payload['name'] = $dto->name;
        }

        if ($dto->file !== null) {
            $newFilePath = $this->fileStorage->store($dto->file, "users/{$userId}/attachments");
            $payload['file_path'] = $newFilePath;
        }

        if ($payload === []) {
            return $attachment;
        }

        try {
            $updated = $this->attachmentRepository->update($attachment, $payload);
        } catch (Throwable $exception) {
            if ($newFilePath !== null) {
                $this->fileStorage->delete($newFilePath);
            }

            throw $exception;
        }

        if ($newFilePath !== null && $oldFilePath !== '' && $oldFilePath !== $newFilePath) {
            $this->fileStorage->delete($oldFilePath);
        }

        return $updated;
    }
}
