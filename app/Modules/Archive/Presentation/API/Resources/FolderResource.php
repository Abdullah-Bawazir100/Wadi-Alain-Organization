<?php

namespace App\Modules\Archive\Presentation\API\Resources;

use App\Models\Folder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Folder
 */
class FolderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $path = $this->getAttribute('path');
        $s3Path = $this->getAttribute('s3_path');
        $breadcrumbs = $this->getAttribute('breadcrumbs');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'parent_id' => $this->parent_id,
            'department_id' => $this->department_id,
            'path' => $this->when(is_string($path) && $path !== '', $path),
            's3_path' => $this->when(is_string($s3Path) && $s3Path !== '', $s3Path),
            'department' => $this->whenLoaded('department', fn () => $this->department !== null ? [
                'id' => $this->department->id,
                'name' => $this->department->name,
                'is_active' => (bool) $this->department->is_active,
            ] : null),
            'creator' => $this->whenLoaded('creator', fn () => $this->creator !== null ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'children_count' => $this->whenCounted('children'),
            'files_count' => $this->whenCounted('files'),
            'breadcrumbs' => $this->when(is_array($breadcrumbs), $breadcrumbs),
            'children' => $this->when(
                $this->relationLoaded('childrenRecursive'),
                fn () => self::collection($this->childrenRecursive)
            ),
            'files' => $this->when(
                $this->relationLoaded('files'),
                fn () => FileResource::collection($this->files)
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
