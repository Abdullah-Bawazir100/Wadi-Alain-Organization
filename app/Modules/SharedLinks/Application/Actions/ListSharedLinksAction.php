<?php

namespace App\Modules\SharedLinks\Application\Actions;

use App\Models\User;
use App\Modules\SharedLinks\Application\DTOs\SharedLinkFilterDTO;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Modules\SharedLinks\Domain\Services\SharedLinkAccessGuard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListSharedLinksAction
{
    public function __construct(
        private readonly SharedLinkRepositoryInterface $sharedLinkRepository,
        private readonly SharedLinkAccessGuard $accessGuard = new SharedLinkAccessGuard,
    ) {}

    public function execute(SharedLinkFilterDTO $filter, ?User $actor = null): LengthAwarePaginator
    {
        $canViewAll = $actor === null || $this->accessGuard->canViewAllLinks($actor);
        $accessibleDepartments = $this->accessGuard->accessibleDepartmentIds($actor);

        $scopedFilter = $filter->withScope(
            onlyOwnLinks: ! $canViewAll,
            actorId: $actor?->id,
            accessibleDepartmentIds: $accessibleDepartments,
        );

        return $this->sharedLinkRepository->paginateForActor($scopedFilter);
    }
}
