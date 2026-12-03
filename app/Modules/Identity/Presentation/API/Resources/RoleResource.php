<?php

namespace App\Modules\Identity\Presentation\API\Resources;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'label' => $this->label ?? $this->name,
            'description' => $this->description,
            'is_system' => (bool) ($this->is_system ?? false),
            'is_template' => (bool) ($this->is_template ?? true),
            'users_count' => (int) ($this->users_count ?? 0),
            'permissions_count' => (int) ($this->permissions_count ?? ($this->relationLoaded('permissions') ? $this->permissions->count() : 0)),
            'permissions' => $this->whenLoaded(
                'permissions',
                fn (): array => $this->permissions->map(function ($permission): array {
                    $enum = SystemPermission::tryFrom($permission->name);
                    $group = (string) ($permission->group ?: ($enum?->group() ?? 'general'));

                    return [
                        'id' => $permission->id,
                        'name' => $permission->name,
                        'group' => $group,
                        'group_label' => SystemPermission::groupLabel($group),
                        'label' => (string) ($permission->label ?: ($enum?->label() ?? $permission->name)),
                    ];
                })->values()->all()
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
