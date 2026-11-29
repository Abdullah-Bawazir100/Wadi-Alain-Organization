<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\UserAttachment;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserAttachmentRepositoryInterface;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetUserAttachmentsAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly UserAttachmentRepositoryInterface $attachmentRepository,
    ) {}

    /**
     * @return LengthAwarePaginator<int, UserAttachment>
     */
    public function execute(int $userId, ?string $search = null, int $perPage = 15): LengthAwarePaginator
    {
        if ($this->userRepository->findById($userId) === null) {
            throw new UserNotFoundException;
        }

        $normalizedSearch = $search !== null && trim($search) !== '' ? trim($search) : null;
        $clampedPerPage = max(1, min(100, $perPage));

        return $this->attachmentRepository->getByUserId($userId, $normalizedSearch, $clampedPerPage);
    }
}
