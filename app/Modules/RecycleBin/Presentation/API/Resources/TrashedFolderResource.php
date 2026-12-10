<?php

namespace App\Modules\RecycleBin\Presentation\API\Resources;

use App\Models\Folder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Folder
 */
class TrashedFolderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $s3Path = $this->getAttribute('s3_path');
        $originalPath = $this->getAttribute('original_path');
        $breadcrumbs = $this->getAttribute('breadcrumbs');
        $trashedChildrenCount = $this->getAttribute('trashed_children_count');
        $trashedFilesCount = $this->getAttribute('trashed_files_count');

        return [
            'item_type' => 'folder',
            'id' => $this->id,
            'name' => $this->name,
            'parent_id' => $this->parent_id,
            'department_id' => $this->department_id,
            'original_path' => $this->when(is_string($originalPath) && $originalPath !== '', $originalPath),
            's3_path' => $this->when(is_string($s3Path) && $s3Path !== '', $s3Path),
            'breadcrumbs' => $this->when(is_array($breadcrumbs), $breadcrumbs),
            'department' => $this->whenLoaded('department', fn () => $this->department !== null ? [
                'id' => $this->department->id,
                'name' => $this->department->name,
                'is_active' => (bool) $this->department->is_active,
            ] : null),
            'creator' => $this->whenLoaded('creator', fn () => $this->creator !== null ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'deleted_by' => $this->whenLoaded('deletedBy', fn () => $this->deletedBy !== null ? [
                'id' => $this->deletedBy->id,
                'name' => $this->deletedBy->name,
            ] : null),
            'deleted_with_parent' => (bool) $this->deleted_with_parent,
            'trashed_children_count' => $this->when(
                $trashedChildrenCount !== null,
                static fn () => (int) $trashedChildrenCount
            ),
            'trashed_files_count' => $this->when(
                $trashedFilesCount !== null,
                static fn () => (int) $trashedFilesCount
            ),
            'children' => $this->when(
                $this->relationLoaded('childrenRecursiveWithTrashed'),
                fn () => self::collection($this->childrenRecursiveWithTrashed)
            ),
            'files' => $this->when(
                $this->relationLoaded('filesWithTrashed'),
                fn () => TrashedFileResource::collection($this->filesWithTrashed)
            ),
            'deleted_at' => $this->deleted_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
