<?php

namespace App\Modules\RecycleBin\Domain\Services;

use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;

class RecycleBinAccessGuard
{
    public function __construct(
        private readonly ArchiveFolderAccessGuard $archiveGuard = new ArchiveFolderAccessGuard,
    ) {}

    /**
     * @return list<int>|null
     */
    public function accessibleDepartmentIds(?User $actor): ?array
    {
        return $this->archiveGuard->accessibleDepartmentIds($actor);
    }

    public function assertCanManageFolder(?User $actor, Folder $folder): void
    {
        $this->archiveGuard->assertCanManageTrashedFolder($actor, $folder);
    }

    public function assertCanManageFile(?User $actor, File $file): void
    {
        $this->archiveGuard->assertCanManageTrashedFile($actor, $file);
    }
}
