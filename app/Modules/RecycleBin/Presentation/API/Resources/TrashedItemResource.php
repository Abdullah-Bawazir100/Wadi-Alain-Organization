<?php

namespace App\Modules\RecycleBin\Presentation\API\Resources;

use App\Models\File;
use App\Models\Folder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrashedItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->resource instanceof Folder) {
            return (new TrashedFolderResource($this->resource))->toArray($request);
        }

        if ($this->resource instanceof File) {
            return (new TrashedFileResource($this->resource))->toArray($request);
        }

        return [];
    }
}
