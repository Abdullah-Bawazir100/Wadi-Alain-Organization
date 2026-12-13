<?php

namespace App\Modules\SharedLinks\Domain\Services;

use App\Models\File;
use App\Models\Folder;
use App\Models\SharedLink;
use App\Models\User;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\SharedLinks\Domain\Exceptions\ProtectedShareTargetException;
use App\Modules\SharedLinks\Domain\Exceptions\SharedResourceUnavailableException;
use App\Modules\SharedLinks\Domain\Exceptions\ShareOutOfScopeException;

class SharedLinkAccessGuard
{
    public function __construct(
        private readonly ArchiveFolderAccessGuard $archiveGuard = new ArchiveFolderAccessGuard,
    ) {}

    public function isSuperAdmin(?User $actor): bool
    {
        return $this->archiveGuard->isSuperAdmin($actor);
    }

    /**
     * @return list<int>|null
     */
    public function accessibleDepartmentIds(?User $actor): ?array
    {
        return $this->archiveGuard->accessibleDepartmentIds($actor);
    }

    public function canViewAllLinks(?User $actor): bool
    {
        return $this->actorHasAnyPermission($actor, [
            SystemPermission::SHARED_LINKS_VIEW->value,
        ]);
    }

    /**
     * @throws ProtectedShareTargetException
     */
    public function assertCanCreateForFolder(?User $actor, Folder $folder, Folder $rootFolder): void
    {
        if ($folder->parent_id === null || (int) $folder->id === (int) $rootFolder->id) {
            throw new ProtectedShareTargetException;
        }

        $this->archiveGuard->assertCanAccessFolder($actor, $folder);
    }

    /**
     * @throws SharedResourceUnavailableException
     */
    public function assertCanCreateForFile(?User $actor, File $file): void
    {
        if ($file->status !== File::STATUS_UPLOADED) {
            throw new SharedResourceUnavailableException('لا يمكن مشاركة ملف لم يكتمل رفعه بعد.');
        }

        $this->archiveGuard->assertCanAccessFile($actor, $file);
    }

    /**
     * @throws ShareOutOfScopeException
     */
    public function assertCanViewLink(?User $actor, SharedLink $link): void
    {
        $this->assertScopedPermission($actor, $link);
    }

    /**
     * @throws ShareOutOfScopeException
     */
    public function assertCanRevokeLink(?User $actor, SharedLink $link): void
    {
        $this->assertScopedPermission($actor, $link, SystemPermission::SHARED_LINKS_REVOKE->value);
    }

    /**
     * @throws ShareOutOfScopeException
     */
    public function assertCanUpdateLink(?User $actor, SharedLink $link): void
    {
        $this->assertScopedPermission($actor, $link, SystemPermission::SHARED_LINKS_UPDATE->value);
    }

    /**
     * Enforces department scope, optional action permission, and ownership when actor lacks `shared-links.view`.
     *
     * @throws ShareOutOfScopeException
     */
    private function assertScopedPermission(?User $actor, SharedLink $link, ?string $requiredPermission = null): void
    {
        if ($actor === null || $this->isSuperAdmin($actor)) {
            return;
        }

        $this->assertDepartmentAccessible($actor, $link->department_id !== null ? (int) $link->department_id : null);

        if ($requiredPermission !== null && ! $this->actorHasAnyPermission($actor, [$requiredPermission])) {
            throw ShareOutOfScopeException::unauthorizedShareManagement();
        }

        if ($this->canViewAllLinks($actor)) {
            return;
        }

        if ((int) $link->created_by !== (int) $actor->id) {
            throw ShareOutOfScopeException::unauthorizedShareManagement();
        }
    }

    /**
     * @throws ShareOutOfScopeException
     */
    private function assertDepartmentAccessible(User $actor, ?int $departmentId): void
    {
        if ($departmentId === null) {
            return;
        }

        $accessible = $this->accessibleDepartmentIds($actor);

        if ($accessible !== null && ! in_array($departmentId, $accessible, true)) {
            throw ShareOutOfScopeException::unauthorizedShareManagement();
        }
    }

    /**
     * @param  list<string>  $permissionNames
     */
    private function actorHasAnyPermission(?User $actor, array $permissionNames): bool
    {
        if ($actor === null || ! $actor->exists) {
            return false;
        }

        if ($this->isSuperAdmin($actor)) {
            return true;
        }

        if ($actor->relationLoaded('permissions') || $actor->relationLoaded('roles')) {
            foreach ($permissionNames as $name) {
                if ($actor->getAllPermissions()->contains('name', $name)) {
                    return true;
                }
            }

            return false;
        }

        foreach ($permissionNames as $name) {
            if ($actor->can($name)) {
                return true;
            }
        }

        return false;
    }
}
