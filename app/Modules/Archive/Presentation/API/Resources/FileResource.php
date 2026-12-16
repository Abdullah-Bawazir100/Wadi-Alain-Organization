<?php

namespace App\Modules\Archive\Presentation\API\Resources;

use App\Models\File;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin File
 */
class FileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isUploaded = $this->status === File::STATUS_UPLOADED;
        $cloudStorage = $isUploaded && app()->bound(ArchiveCloudStorageInterface::class)
            ? app(ArchiveCloudStorageInterface::class)
            : null;

        $sizeBytes = (int) $this->size;
        $path = $this->getAttribute('path');
        $folderPath = $this->getAttribute('folder_path');
        $breadcrumbs = $this->getAttribute('breadcrumbs');

        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            'extension' => $this->extension,
            'mime_type' => $this->mime_type,
            'size_bytes' => $sizeBytes,
            'size_human' => $this->formatBytes($sizeBytes),
            'status' => $this->status,
            'status_label' => $this->statusLabel($this->status),
            'bucket' => $this->bucket,
            'storage_key' => $this->storage_key,
            'thumbnail_key' => $this->thumbnail_key,
            'folder_id' => $this->folder_id,
            'path' => $this->when(is_string($path) && $path !== '', $path),
            'folder_path' => $this->when(is_string($folderPath) && $folderPath !== '', $folderPath),
            'breadcrumbs' => $this->when(is_array($breadcrumbs), $breadcrumbs),
            'folder' => $this->whenLoaded('folder', fn () => $this->folder !== null ? [
                'id' => $this->folder->id,
                'name' => $this->folder->name,
                'department_id' => $this->folder->department_id,
                'parent_id' => $this->folder->parent_id,
            ] : null),
            'uploader' => $this->whenLoaded('uploader', fn () => $this->uploader !== null ? [
                'id' => $this->uploader->id,
                'name' => $this->uploader->name,
            ] : null),
            'thumbnail_url' => ($this->thumbnail_key !== null && trim($this->thumbnail_key) !== '')
                ? $cloudStorage?->temporaryViewUrl($this->thumbnail_key, 'image/webp')
                : null,
            'view_url' => $cloudStorage?->temporaryViewUrl($this->storage_key, $this->mime_type),
            'download_url' => $cloudStorage?->temporaryDownloadUrl($this->storage_key, $this->original_name),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            File::STATUS_PENDING => 'قيد الانتظار',
            File::STATUS_UPLOADING => 'جاري الرفع',
            File::STATUS_UPLOADED => 'تم الرفع',
            File::STATUS_FAILED => 'فشل الرفع',
            default => $status,
        };
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1048576) {
            return round($bytes / 1024, 2).' KB';
        }

        return round($bytes / 1048576, 2).' MB';
    }
}
