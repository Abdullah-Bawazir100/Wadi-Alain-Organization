<?php

namespace App\Modules\Archive\Infrastructure\Services;

use App\Models\Department;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Archive\Contracts\DepartmentArchiveProvisionerInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class ArchiveDepartmentFolderProvisioner implements DepartmentArchiveProvisionerInterface
{
    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
    ) {}

    public function provisionForDepartment(Department $department, ?User $actor = null): Folder
    {
        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName)
            ?? $this->folderRepository->findOrCreateRootFolder($rootName, $actor?->id);

        $rootId = (int) $rootFolder->id;
        $departmentId = (int) $department->id;

        $existingDeptFolder = $this->folderRepository->findDepartmentFolderUnderParent($departmentId, $rootId);

        if ($existingDeptFolder !== null) {
            return $existingDeptFolder;
        }

        $folderName = trim((string) $department->name);
        $ancestorNames = [$rootFolder->name, $folderName];
        $s3Path = $this->cloudStorage->buildFolderS3Path($ancestorNames);

        if ($this->cloudStorage->isCloudConfigured()) {
            $s3Path = $this->cloudStorage->ensureFolderOnCloud($ancestorNames);
        }

        $existingSameName = $this->folderRepository->findSiblingByName($folderName, $rootId);

        if ($existingSameName !== null && $existingSameName->department_id === null) {
            $folder = $this->folderRepository->assignDepartment($existingSameName, $departmentId);
        } else {
            $folder = $this->folderRepository->create([
                'name' => $folderName,
                'department_id' => $departmentId,
                'parent_id' => $rootId,
                'created_by' => $actor?->id,
            ]);
        }

        $folder->setAttribute('s3_path', $s3Path);

        $this->cacheInvalidator->clear();

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'archive',
            event: ActivityEvent::CREATED->value,
            description: "تم إنشاء مجلد الأرشيف ({$folder->name}) الخاص بالقسم ({$department->name}).",
            subject: $folder,
            causer: $actor,
            properties: [
                's3_path' => $s3Path,
                'parent_id' => $rootId,
                'department_id' => $departmentId,
                'auto_provisioned' => true,
            ],
        ));

        return $folder;
    }
}
