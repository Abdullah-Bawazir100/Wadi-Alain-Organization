<?php

namespace App\Modules\Users\Application\Actions;

use App\Models\UserAttachment;
use App\Modules\Users\Domain\Repositories\UserAttachmentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetAllUserAttachmentsAction
{
    public function __construct(
        private readonly UserAttachmentRepositoryInterface $attachmentRepository,
    ) {}

    /**
     * @return LengthAwarePaginator<int, UserAttachment>
     */
    public function execute(?string $search = null, ?int $userId = null, int $perPage = 15): LengthAwarePaginator
    {
        $normalizedSearch = $search !== null && trim($search) !== '' ? trim($search) : null;
        $clampedPerPage = max(1, min(100, $perPage));

        return $this->attachmentRepository->paginateAll($normalizedSearch, $userId, $clampedPerPage);
    }
}
