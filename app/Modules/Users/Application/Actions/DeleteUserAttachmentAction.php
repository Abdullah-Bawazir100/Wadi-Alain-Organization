<?php

namespace App\Modules\Users\Application\Actions;

use App\Modules\Users\Domain\Repositories\UserAttachmentRepositoryInterface;
use App\Shared\Storage\Contracts\FileStorageInterface;

class DeleteUserAttachmentAction
{
    public function __construct(
        private readonly FindUserAttachmentAction $findUserAttachmentAction,
        private readonly UserAttachmentRepositoryInterface $attachmentRepository,
        private readonly FileStorageInterface $fileStorage,
    ) {}

    public function execute(int $userId, int $attachmentId): void
    {
        $attachment = $this->findUserAttachmentAction->execute($userId, $attachmentId);
        $filePath = $attachment->file_path;

        $this->attachmentRepository->delete($attachment);

        if ($filePath !== '') {
            $this->fileStorage->delete($filePath);
        }
    }
}
