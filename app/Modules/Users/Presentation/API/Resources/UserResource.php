<?php

namespace App\Modules\Users\Presentation\API\Resources;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use App\Shared\Support\PublicEndpointUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
                ? PublicEndpointUrl::signedRoute($request, 'users.image', [
                    'user' => $this->id,
                    'v' => $this->updated_at?->getTimestamp() ?? 0,
                ])
                : null,
            'is_active' => (bool) $this->is_active,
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
                fn (): array => $this->roles->map(function ($role): array {
                    $item = [
                        'id' => $role->id,
                        'name' => $role->name,
                        'label' => $role->label ?? $role->name,
                        'is_system' => (bool) ($role->is_system ?? false),
                        'is_template' => (bool) ($role->is_template ?? true),
                    ];

                    if ($role->relationLoaded('permissions')) {
                        $item['permissions'] = $role->name === SystemRole::SUPER_ADMIN->value
                            ? SystemPermission::values()
                            : $role->permissions->pluck('name')->values()->all();
                    }

                    return $item;
                })->values()->all()
            ),
            'last_login_at' => $this->last_login_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
