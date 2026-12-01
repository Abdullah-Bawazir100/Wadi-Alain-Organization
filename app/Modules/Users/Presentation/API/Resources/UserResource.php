<?php

namespace App\Modules\Users\Presentation\API\Resources;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'user_name' => $this->user_name,
            'email' => $this->email,
            'image' => is_string($this->image) && $this->image !== ''
                ? url(URL::signedRoute('users.image', [
                    'user' => $this->id,
                    'v' => $this->updated_at?->getTimestamp() ?? 0,
                ], absolute: false))
                : null,
            'is_active' => (bool) $this->is_active,
            'has_custom_permissions' => (bool) $this->has_custom_permissions,
            'custom_role' => $this->custom_role_name,
            'must_change_password' => (bool) $this->must_change_password,
            'departments' => $this->whenLoaded(
                'departments',
                fn (): array => $this->departments->map(fn ($department): array => [
                    'id' => $department->id,
                    'name' => $department->name,
                    'is_active' => (bool) $department->is_active,
                    'user_is_active' => (bool) ($department->pivot?->is_active ?? true),
                ])->values()->all()
            ),
            'roles' => $this->whenLoaded(
                'roles',
                fn (): array => $this->roles->map(fn ($role): array => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'label' => $role->label ?? $role->name,
                    'is_system' => (bool) ($role->is_system ?? false),
                ])->values()->all()
            ),
            'permissions' => $this->when(
                $this->relationLoaded('roles')
                    && $this->roles->every(fn ($role): bool => $role->relationLoaded('permissions'))
                    && $this->relationLoaded('permissions'),
                function (): array {
                    if ($this->roles->contains(fn ($role): bool => $role->name === SystemRole::SUPER_ADMIN->value)) {
                        return SystemPermission::values();
                    }

                    if ($this->has_custom_permissions) {
                        return $this->permissions->pluck('name')->unique()->values()->all();
                    }

                    return $this->roles
                        ->flatMap(fn ($role) => $role->permissions->pluck('name'))
                        ->merge($this->permissions->pluck('name'))
                        ->unique()
                        ->values()
                        ->all();
                }
            ),
            'last_login_at' => $this->last_login_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
