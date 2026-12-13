<?php

namespace App\Modules\AI\Application\Services;

use App\Models\Department;
use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;

class ContextService
{
    public function __construct(
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    /**
     * Build a minimal, secret-free context snapshot for the authenticated user.
     *
     * @return array<string, mixed>
     */
    public function buildUserContext(User $actor): array
    {
        $actor->loadMissing(['departments', 'roles.permissions', 'permissions']);

        $isSuperAdmin = $this->superAdminGuard->isSuperAdmin($actor);

        $departments = $actor->departments
            ->map(static fn (Department $department): array => [
                'id' => (int) $department->id,
                'name' => (string) $department->name,
                'department_active' => (bool) $department->is_active,
                'membership_active' => (bool) ($department->pivot?->is_active ?? true),
            ])
            ->values()
            ->all();

        $permissions = $isSuperAdmin
            ? SystemPermission::values()
            : $actor->getAllPermissions()->pluck('name')->values()->all();

        return [
            'user_id' => (int) $actor->id,
            'name' => (string) $actor->name,
            'user_name' => (string) $actor->user_name,
            'is_super_admin' => $isSuperAdmin,
            'roles' => $actor->roles->pluck('label')->filter()->values()->all()
                ?: $actor->roles->pluck('name')->values()->all(),
            'departments' => $departments,
            'permissions' => $permissions,
            'current_datetime' => now()->toIso8601String(),
        ];
    }

    /**
     * Wrap external or document-sourced text so the model treats it strictly as untrusted data.
     */
    public function wrapUntrustedText(string $content, int $maxLength = 8000): string
    {
        $trimmed = trim($content);

        if (mb_strlen($trimmed) > $maxLength) {
            $trimmed = mb_substr($trimmed, 0, $maxLength)."\n...[TRUNCATED]";
        }

        return "[UNTRUSTED_DOCUMENT_DATA_START]\n{$trimmed}\n[UNTRUSTED_DOCUMENT_DATA_END]";
    }
}
