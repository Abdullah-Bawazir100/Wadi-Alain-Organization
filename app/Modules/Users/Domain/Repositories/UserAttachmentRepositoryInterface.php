<?php

namespace App\Modules\Users\Domain\Repositories;

use App\Models\UserAttachment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface UserAttachmentRepositoryInterface
{
    /**
     * @return LengthAwarePaginator<int, UserAttachment>
     */
    public function paginateAll(?string $search = null, ?int $userId = null, int $perPage = 15): LengthAwarePaginator;

    /**
     * @return LengthAwarePaginator<int, UserAttachment>
     */
    public function getByUserId(int $userId, ?string $search = null, int $perPage = 15): LengthAwarePaginator;

    public function findForUser(int $userId, int $attachmentId): ?UserAttachment;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): UserAttachment;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(UserAttachment $attachment, array $data): UserAttachment;

    public function delete(UserAttachment $attachment): void;
}
