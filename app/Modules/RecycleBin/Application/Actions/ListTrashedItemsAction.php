<?php

namespace App\Modules\RecycleBin\Application\Actions;

use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\RecycleBin\Application\DTOs\RecycleBinFilterDTO;
use App\Modules\RecycleBin\Application\Services\RecycleBinSupportService;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use App\Modules\RecycleBin\Domain\Services\RecycleBinAccessGuard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListTrashedItemsAction
{
    public function __construct(
        private readonly RecycleBinRepositoryInterface $recycleBinRepository,
        private readonly RecycleBinSupportService $support,
        private readonly RecycleBinAccessGuard $accessGuard = new RecycleBinAccessGuard,
    ) {}

    public function execute(RecycleBinFilterDTO $filter, ?User $actor = null): LengthAwarePaginator
    {
        $scopedFilter = $filter->withAccessibleDepartmentIds(
            $this->accessGuard->accessibleDepartmentIds($actor)
        );

        $paginator = $this->recycleBinRepository->paginate($scopedFilter);

        $paginator->getCollection()->each(function (mixed $item): void {
            if ($item instanceof Folder) {
                $this->support->attachFolderMetadata($item, recursive: false);
            } elseif ($item instanceof File) {
                $this->support->attachFileMetadata($item);
            }
        });

        return $paginator;
    }
}
