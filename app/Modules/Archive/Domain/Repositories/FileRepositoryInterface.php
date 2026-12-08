<?php

namespace App\Modules\Archive\Domain\Repositories;

use App\Models\File;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface FileRepositoryInterface
{
    /**
     * @param  array{
     *     original_name: string,
     *     storage_key: string,
     *     bucket: string,
     *     mime_type: string|null,
     *     extension: string|null,
     *     status: string,
     *     size: int,
     *     folder_id: int,
     *     uploaded_by: int|null
     * }  $attributes
     */
    public function create(array $attributes): File;

    public function findById(int $id): ?File;

    public function updateStatus(int $id, string $status): ?File;

    public function paginate(FileFilterDTO $filter): LengthAwarePaginator;
}
