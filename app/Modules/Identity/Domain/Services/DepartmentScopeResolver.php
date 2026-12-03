<?php

namespace App\Modules\Identity\Domain\Services;

use App\Models\User;
use App\Modules\Identity\Domain\ValueObjects\DepartmentScope;

class DepartmentScopeResolver
{
    public function __construct(
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    public function resolveFor(?User $actor): DepartmentScope
    {
        if ($actor === null || $this->superAdminGuard->isSuperAdmin($actor)) {
            return DepartmentScope::unrestricted();
        }

        if ($actor->relationLoaded('departments')) {
            /** @var list<int> $ids */
            $ids = $actor->departments
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

            return DepartmentScope::forDepartments($ids);
        }

        if (! $actor->exists) {
            return DepartmentScope::forDepartments([]);
        }

        /** @var list<int> $ids */
        $ids = $actor->departments()
            ->pluck('departments.id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        return DepartmentScope::forDepartments($ids);
    }
}
