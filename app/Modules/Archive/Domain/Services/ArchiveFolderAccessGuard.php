<?php

namespace App\Modules\Archive\Domain\Services;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Exceptions\ProtectedArchiveFolderException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Department-scoped access rules for the Archive module.
 *
 * - Super Admin (or a system call without actor) can access everything.
 * - Any other user can access General Folders (department_id = null) and folders that belong to
 *   their ACTIVE department(s) only (departments.is_active = true AND departments_users.is_active = true).
 *   A user whose department (or department membership) was deactivated therefore sees General Folders only.
 */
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
     * Department IDs the actor may access, or null when the actor is unrestricted (Super Admin / system call).
     *
     * @return list<int>|null
     */
    public function accessibleDepartmentIds(?User $actor): ?array
    {
        if ($actor === null || $this->isSuperAdmin($actor)) {
            return null;
        }

        return $this->activeDepartmentIds($actor);
    }

    /**
     * @param  list<int>|null  $accessibleDepartmentIds
     */
    public function canAccessFolderWith(Folder $folder, ?array $accessibleDepartmentIds): bool
    {
        if ($accessibleDepartmentIds === null || $folder->department_id === null) {
            return true;
        }

        return in_array((int) $folder->department_id, $accessibleDepartmentIds, true);
    }

    public function canAccessFolder(?User $actor, Folder $folder): bool
    {
        return $this->canAccessFolderWith($folder, $this->accessibleDepartmentIds($actor));
    }

    /**
     * @throws UnauthorizedDepartmentFolderAccessException
     */
    public function assertCanAccessFolder(?User $actor, Folder $folder): void
    {
        if (! $this->canAccessFolder($actor, $folder)) {
            throw UnauthorizedDepartmentFolderAccessException::cannotAccessFolder();
        }
    }

    /**
     * @throws UnauthorizedDepartmentFolderAccessException
     */
    public function assertCanAccessFile(?User $actor, File $file): void
    {
        $ids = $this->accessibleDepartmentIds($actor);

        if ($ids === null) {
            return;
        }

        $folder = $file->relationLoaded('folder') ? $file->folder : $file->folder()->first();

        if ($folder === null || ! $this->canAccessFolderWith($folder, $ids)) {
            throw UnauthorizedDepartmentFolderAccessException::cannotAccessFile();
        }
    }

    /**
     * Non-Super-Admin users can create folders only inside accessible parents (General Folders / own departments),
     * and the resulting folder must be general or belong to one of their active departments.
     *
     * @throws UnauthorizedDepartmentFolderAccessException
     */
    public function assertCanCreateFolder(?User $actor, Folder $parent, ?int $resultingDepartmentId): void
    {
        $ids = $this->accessibleDepartmentIds($actor);

        if ($ids === null) {
            return;
        }

        if (! $this->canAccessFolderWith($parent, $ids)) {
            throw UnauthorizedDepartmentFolderAccessException::cannotAccessFolder();
        }

        if ($resultingDepartmentId !== null && ! in_array($resultingDepartmentId, $ids, true)) {
            throw UnauthorizedDepartmentFolderAccessException::cannotCreateInDepartment();
        }
    }

    /**
     * Recursively removes nested subfolders the actor cannot access from the loaded childrenRecursive tree.
     *
     * @param  list<int>|null  $accessibleDepartmentIds
     */
    public function pruneInaccessibleChildren(Folder $folder, ?array $accessibleDepartmentIds): Folder
    {
        if ($accessibleDepartmentIds === null || ! $folder->relationLoaded('childrenRecursive')) {
            return $folder;
        }

        /** @var EloquentCollection<int, Folder> $children */
        $children = $folder->getRelation('childrenRecursive');

        $visible = $children
            ->filter(fn (Folder $child): bool => $this->canAccessFolderWith($child, $accessibleDepartmentIds))
            ->each(fn (Folder $child): Folder => $this->pruneInaccessibleChildren($child, $accessibleDepartmentIds))
            ->values();

        $folder->setRelation('childrenRecursive', $visible);

        if (array_key_exists('children_count', $folder->getAttributes())) {
            $folder->setAttribute('children_count', $visible->count());
        }

        return $folder;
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
