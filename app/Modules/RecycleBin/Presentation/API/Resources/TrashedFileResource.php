<?php

namespace App\Modules\RecycleBin\Presentation\API\Resources;

use App\Models\File;
use App\Modules\Archive\Presentation\API\Resources\FileResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin File
 */
class TrashedFileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $breadcrumbs = $this->getAttribute('breadcrumbs');
        $originalPath = $this->getAttribute('original_path');

        return array_merge((new FileResource($this->resource))->toArray($request), [
            'item_type' => 'file',
            'original_path' => $this->when(is_string($originalPath) && $originalPath !== '', $originalPath),
            'breadcrumbs' => $this->when(is_array($breadcrumbs), $breadcrumbs),
            'folder' => $this->whenLoaded('folder', fn () => $this->folder !== null ? [
                'id' => $this->folder->id,
                'name' => $this->folder->name,
                'department_id' => $this->folder->department_id,
                'parent_id' => $this->folder->parent_id,
                'is_deleted' => $this->folder->deleted_at !== null,
                'department' => $this->folder->relationLoaded('department') && $this->folder->department !== null ? [
                    'id' => $this->folder->department->id,
                    'name' => $this->folder->department->name,
                    'is_active' => (bool) $this->folder->department->is_active,
                ] : null,
            ] : null),
            'deleted_by' => $this->whenLoaded('deletedBy', fn () => $this->deletedBy !== null ? [
                'id' => $this->deletedBy->id,
                'name' => $this->deletedBy->name,
            ] : null),
            'deleted_with_parent' => (bool) $this->deleted_with_parent,
            'deleted_at' => $this->deleted_at?->toISOString(),
        ]);
    }
}
