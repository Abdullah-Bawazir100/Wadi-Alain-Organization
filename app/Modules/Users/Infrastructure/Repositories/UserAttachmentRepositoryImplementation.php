<?php

namespace App\Modules\Users\Infrastructure\Repositories;

use App\Models\UserAttachment;
use App\Modules\Users\Domain\Repositories\UserAttachmentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class UserAttachmentRepositoryImplementation implements UserAttachmentRepositoryInterface
{
    public function paginateAll(?string $search = null, ?int $userId = null, int $perPage = 15): LengthAwarePaginator
    {
        return UserAttachment::query()
            ->with(['user', 'uploader'])
            ->when(
                $userId !== null,
                fn (Builder $query) => $query->where('user_id', $userId)
            )
            ->when(
                $search !== null,
                function (Builder $query) use ($search): void {
                    $like = '%'.$search.'%';

                    $query->where(function (Builder $subQuery) use ($like): void {
                        $subQuery->where('name', 'like', $like)
                            ->orWhereHas(
                                'user',
                                fn (Builder $userQuery) => $userQuery
                                    ->where('name', 'like', $like)
                                    ->orWhere('user_name', 'like', $like)
                            );
                    });
                }
            )
            ->latest('id')
            ->paginate($perPage);
    }

    public function getByUserId(int $userId, ?string $search = null, int $perPage = 15): LengthAwarePaginator
    {
        return UserAttachment::query()
            ->with('uploader')
            ->where('user_id', $userId)
            ->when(
                $search !== null,
                fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%')
            )
            ->latest('id')
            ->paginate($perPage);
    }

    public function findForUser(int $userId, int $attachmentId): ?UserAttachment
    {
        return UserAttachment::query()
            ->with('uploader')
            ->where('user_id', $userId)
            ->find($attachmentId);
    }

    public function create(array $data): UserAttachment
    {
        return UserAttachment::create($data)->load('uploader');
    }

    public function update(UserAttachment $attachment, array $data): UserAttachment
    {
        $attachment->update($data);

        return $attachment->refresh()->load('uploader');
    }

    public function delete(UserAttachment $attachment): void
    {
        $attachment->delete();
    }
}
