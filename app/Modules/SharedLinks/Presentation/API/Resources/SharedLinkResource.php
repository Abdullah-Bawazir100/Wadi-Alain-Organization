<?php

namespace App\Modules\SharedLinks\Presentation\API\Resources;

use App\Models\SharedLink;
use App\Modules\SharedLinks\Domain\Contracts\ShareTokenGeneratorInterface;
use App\Modules\SharedLinks\Domain\Enums\ShareResourceType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * @mixin SharedLink
 */
class SharedLinkResource extends JsonResource
{
    public function __construct(
        mixed $resource,
        private readonly ?string $shareUrl = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'title' => $this->title,
            'resource_type' => $this->resource_type,
            'resource_id' => (int) $this->resource_id,
            'resource_name' => $this->resolveResourceName(),
            'status' => $this->status(),
            'allow_view' => (bool) $this->allow_view,
            'allow_download' => (bool) $this->allow_download,
            'password_protected' => $this->requiresPassword(),
            'share_url' => $this->resolveShareUrl(),
            'department_id' => $this->department_id !== null ? (int) $this->department_id : null,
            'department' => $this->whenLoaded('department', fn () => $this->department !== null ? [
                'id' => $this->department->id,
                'name' => $this->department->name,
                'is_active' => (bool) $this->department->is_active,
            ] : null),
            'creator' => $this->whenLoaded('creator', fn () => $this->creator !== null ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'revoker' => $this->whenLoaded('revoker', fn () => $this->revoker !== null ? [
                'id' => $this->revoker->id,
                'name' => $this->revoker->name,
            ] : null),
            'access_count' => (int) $this->access_count,
            'download_count' => (int) $this->download_count,
            'last_accessed_at' => $this->last_accessed_at?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'revoked_at' => $this->revoked_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    private function resolveShareUrl(): ?string
    {
        if (
            $this->shareUrl !== null
            && str_contains($this->shareUrl, '/')
        ) {
            return $this->shareUrl;
        }

        $encrypted = $this->getAttributes()['token_encrypted'] ?? null;

        if (! is_string($encrypted) || trim($encrypted) === '') {
            return null;
        }

        try {
            $plainToken = Crypt::decryptString($encrypted);

            if (app()->bound(ShareTokenGeneratorInterface::class)) {
                return app(ShareTokenGeneratorInterface::class)->buildPublicUrl($plainToken);
            }

            $baseUrl = rtrim((string) config('sharing.frontend_url', config('app.url', 'http://localhost')), '/');
            $prefix = trim((string) config('sharing.public_path_prefix', 'share'), '/');

            return $prefix !== ''
                ? "{$baseUrl}/{$prefix}/{$plainToken}"
                : "{$baseUrl}/{$plainToken}";
        } catch (Throwable) {
            return null;
        }
    }

    private function resolveResourceName(): ?string
    {
        if ($this->resource_type === ShareResourceType::FOLDER->value && $this->relationLoaded('folder')) {
            return $this->folder?->name;
        }

        if ($this->resource_type === ShareResourceType::FILE->value && $this->relationLoaded('file')) {
            return $this->file?->original_name;
        }

        return null;
    }
}
