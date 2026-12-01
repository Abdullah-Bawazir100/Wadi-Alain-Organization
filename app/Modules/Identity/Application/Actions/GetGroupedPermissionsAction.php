<?php

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;

class GetGroupedPermissionsAction
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ) {}

    /**
     * @return list<array{
     *     group: string,
     *     label: string,
     *     permissions: list<array{id: int, name: string, label: string}>
     * }>
     */
    public function execute(): array
    {
        $grouped = [];

        foreach ($this->roleRepository->allPermissions() as $permission) {
            $enum = SystemPermission::tryFrom($permission->name);
            $groupKey = (string) ($permission->group ?: ($enum?->group() ?? 'general'));
            $label = (string) ($permission->label ?: ($enum?->label() ?? $permission->name));

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'group' => $groupKey,
                    'label' => SystemPermission::groupLabel($groupKey),
                    'permissions' => [],
                ];
            }

            $grouped[$groupKey]['permissions'][] = [
                'id' => (int) $permission->id,
                'name' => $permission->name,
                'label' => $label,
            ];
        }

        $ordered = [];

        foreach (SystemPermission::groupOrder() as $groupKey) {
            if (isset($grouped[$groupKey])) {
                $ordered[] = $grouped[$groupKey];
                unset($grouped[$groupKey]);
            }
        }

        foreach ($grouped as $remaining) {
            $ordered[] = $remaining;
        }

        return $ordered;
    }
}
