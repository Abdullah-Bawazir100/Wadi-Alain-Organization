<?php

namespace App\Modules\Archive\Infrastructure\Repositories;

use App\Models\File;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class FileRepositoryImplementation implements FileRepositoryInterface
{
    public function create(array $attributes): File
    {
        $file = File::query()->create($attributes);

        return $file->load(['folder:id,name,department_id,parent_id', 'uploader:id,name']);
    }

    public function findById(int $id): ?File
    {
        return File::query()
            ->with(['folder:id,name,department_id,parent_id', 'uploader:id,name'])
            ->find($id);
    }

    public function updateStatus(int $id, string $status): ?File
    {
        $file = File::query()->find($id);

        if ($file === null) {
            return null;
        }

        $file->forceFill(['status' => $status])->save();

        return $file->refresh()->load(['folder:id,name,department_id,parent_id', 'uploader:id,name']);
    }

    public function paginate(FileFilterDTO $filter): LengthAwarePaginator
    {
        return File::query()
            ->with(['folder:id,name,department_id,parent_id', 'uploader:id,name'])
            ->when(
                $filter->folderId !== null,
                static fn (Builder $query) => $query->where('folder_id', $filter->folderId)
            )
            ->when(
                $filter->departmentId !== null,
                static fn (Builder $query) => $query->whereHas(
                    'folder',
                    static fn (Builder $folderQuery) => $folderQuery->where('department_id', $filter->departmentId)
                )
            )
            ->when(
                $filter->status !== null,
                static fn (Builder $query) => $query->where('status', $filter->status)
            )
            ->when(
                $filter->extension !== null,
                static fn (Builder $query) => $query->where('extension', $filter->extension)
            )
            ->when(
                $filter->search !== null,
                static fn (Builder $query) => $query->where('original_name', 'like', '%'.$filter->search.'%')
            )
            ->latest('id')
            ->paginate($filter->perPage);
    }
}
