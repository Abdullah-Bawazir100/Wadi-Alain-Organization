<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\UserAttachment;
use App\Modules\Users\Domain\Exceptions\UserAttachmentNotFoundException;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserAttachmentRepositoryInterface;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;

class FindUserAttachmentAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly UserAttachmentRepositoryInterface $attachmentRepository,
    ) {}

    public function execute(int $userId, int $attachmentId): UserAttachment
    {
        if ($this->userRepository->findById($userId) === null) {
            throw new UserNotFoundException;
        }

        $attachment = $this->attachmentRepository->findForUser($userId, $attachmentId);

        if ($attachment === null) {
            throw new UserAttachmentNotFoundException;
        }

        return $attachment;
    }
}
