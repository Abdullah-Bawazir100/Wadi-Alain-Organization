<?php

namespace App\Modules\Departments\Presentation\API\Resources;

use App\Modules\Users\Presentation\API\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DepartmentWithUsersResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'is_active' => (bool) $this->is_active,
            'users_count' => (int) ($this->users_count ?? ($this->relationLoaded('users') ? $this->users->count() : 0)),
            'users' => $this->whenLoaded(
                'users',
                fn (): array => $this->users->map(function ($user) use ($request): array {
                    return [
                        ...(new UserResource($user))->resolve($request),
                        'is_active_in_department' => (bool) ($user->pivot?->is_active ?? true),
                    ];
                })->values()->all()
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
