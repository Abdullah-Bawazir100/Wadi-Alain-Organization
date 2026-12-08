<?php

namespace App\Modules\Archive\Domain\Services;

use App\Models\Department;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Exceptions\ProtectedArchiveFolderException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;

class ArchiveFolderAccessGuard
{
    public function __construct(
        private readonly SuperAdminGuard $superAdminGuard = new SuperAdminGuard,
    ) {}

    public function isSuperAdmin(?User $actor): bool
    {
        return $this->superAdminGuard->isSuperAdmin($actor);
    }

    /**
     * Super Admin can update ANY folder (including the Root Folder and Department Main Folders).
     * Non-Super-Admin users (who hold archive.update-folders permission) can ONLY update subfolders belonging to their own active department(s).
     *
     * @throws ProtectedArchiveFolderException
     * @throws UnauthorizedDepartmentFolderAccessException
     */
    public function assertCanUpdateFolder(?User $actor, Folder $folder, Folder $rootFolder): void
    {
        if ($this->isSuperAdmin($actor)) {
            return;
        }

        if ($folder->parent_id === null || (int) $folder->id === (int) $rootFolder->id) {
            throw ProtectedArchiveFolderException::cannotUpdateRootFolder();
        }

        if ((int) $folder->parent_id === (int) $rootFolder->id && $folder->department_id !== null) {
            throw ProtectedArchiveFolderException::cannotUpdateDepartmentFolder((string) $folder->name);
        }

        $activeDepartmentIds = $this->activeDepartmentIds($actor);

        if ($folder->department_id === null || ! in_array((int) $folder->department_id, $activeDepartmentIds, true)) {
            throw UnauthorizedDepartmentFolderAccessException::cannotModifyOutsideOwnDepartment();
        }
    }

    /**
     * Root Folder and Department Main Folders cannot be moved into other folders.
     * Super Admin can move any other folder anywhere.
     * Non-Super-Admin users (who hold archive.update-folders permission) can ONLY move subfolders from their own active department(s)
     * either within their own active department(s) OR directly to the Root Folder.
     *
     * @throws ProtectedArchiveFolderException
     * @throws UnauthorizedDepartmentFolderAccessException
     */
    public function assertCanMoveFolder(?User $actor, Folder $folder, Folder $targetParent, Folder $rootFolder): void
    {
        if ($folder->parent_id === null || (int) $folder->id === (int) $rootFolder->id) {
            throw ProtectedArchiveFolderException::rootFolder();
        }

        if ((int) $folder->parent_id === (int) $rootFolder->id && $folder->department_id !== null) {
            throw ProtectedArchiveFolderException::departmentFolder((string) $folder->name);
        }

        if ($this->isSuperAdmin($actor)) {
            return;
        }

        $activeDepartmentIds = $this->activeDepartmentIds($actor);

        if ($folder->department_id === null || ! in_array((int) $folder->department_id, $activeDepartmentIds, true)) {
            throw UnauthorizedDepartmentFolderAccessException::cannotModifyOutsideOwnDepartment();
        }

        $isTargetRoot = (int) $targetParent->id === (int) $rootFolder->id || $targetParent->parent_id === null;
        $isTargetInOwnDepartment = $targetParent->department_id !== null
            && in_array((int) $targetParent->department_id, $activeDepartmentIds, true);

        if (! $isTargetRoot && ! $isTargetInOwnDepartment) {
            throw UnauthorizedDepartmentFolderAccessException::cannotMoveToTargetDepartment();
        }
    }

    /**
     * @return list<int>
     */
    private function activeDepartmentIds(?User $user): array
    {
        if ($user === null || ! $user->exists) {
            return [];
        }

        $departments = $user->relationLoaded('departments')
            ? $user->departments
            : $user->departments()->get();

        return $departments
            ->filter(
                static fn (Department $department): bool => (bool) $department->is_active
                    && (bool) ($department->pivot?->is_active ?? true)
            )
            ->map(static fn (Department $department): int => (int) $department->id)
            ->values()
            ->all();
    }
}
