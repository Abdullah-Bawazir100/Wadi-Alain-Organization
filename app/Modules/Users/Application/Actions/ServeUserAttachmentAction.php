<?php

namespace App\Modules\Users\Application\Actions;

use App\Modules\Users\Domain\Exceptions\UserAttachmentNotFoundException;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServeUserAttachmentAction
{
    public function __construct(
        private readonly FindUserAttachmentAction $findUserAttachmentAction,
        private readonly FileStorageInterface $fileStorage,
    ) {}

    public function execute(int $userId, int $attachmentId, bool $download = false): StreamedResponse
    {
        $attachment = $this->findUserAttachmentAction->execute($userId, $attachmentId);

        if (! $this->fileStorage->exists($attachment->file_path)) {
            throw new UserAttachmentNotFoundException('ملف المرفق غير موجود في وحدة التخزين.');
        }

        return $this->fileStorage->serve(
            path: $attachment->file_path,
            filename: $attachment->name,
            download: $download,
        );
    }
}
