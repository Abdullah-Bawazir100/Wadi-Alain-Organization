<?php

namespace App\Modules\Archive\Infrastructure\Services;

use App\Models\Department;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Application\Services\ArchiveFolderSubtreeRelocator;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\DuplicateFolderNameException;
use App\Modules\Archive\Domain\Exceptions\FolderHasPendingUploadsException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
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
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly ArchiveFolderSubtreeRelocator $subtreeRelocator = new ArchiveFolderSubtreeRelocator,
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

    public function syncDepartmentName(Department $department, string $oldName, ?User $actor = null): Folder
    {
        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName)
            ?? $this->folderRepository->findOrCreateRootFolder($rootName, $actor?->id);

        $rootId = (int) $rootFolder->id;
        $departmentId = (int) $department->id;
        $newName = trim((string) $department->name);

        $deptFolder = $this->folderRepository->findDepartmentFolderUnderParent($departmentId, $rootId);

        if ($deptFolder === null) {
            return $this->provisionForDepartment($department, $actor);
        }

        $oldFolderName = trim((string) $deptFolder->name);

        if ($oldFolderName === $newName) {
            return $deptFolder;
        }

        if ($this->folderRepository->existsSiblingWithName($newName, $rootId, (int) $deptFolder->id)) {
            throw new DuplicateFolderNameException($newName);
        }

        $subtreeFolderIds = $this->folderRepository->collectSubtreeFolderIds((int) $deptFolder->id);

        if ($this->fileRepository->hasInFlightUploadsInFolders($subtreeFolderIds)) {
            throw new FolderHasPendingUploadsException(
                'لا يمكن تحديث اسم القسم حالياً لوجود ملفات قيد الرفع داخل مجلده في الأرشيف. يرجى الانتظار حتى يكتمل رفعها.'
            );
        }

        $oldChain = $this->folderRepository->resolveAncestorChain($deptFolder);
        $oldS3Path = $this->cloudStorage->buildFolderS3Path(array_column($oldChain, 'name'));

        $updatedFolder = $this->folderRepository->updateName($deptFolder, $newName);

        $newChain = $this->folderRepository->resolveAncestorChain($updatedFolder);
        $newS3Path = $this->cloudStorage->buildFolderS3Path(array_column($newChain, 'name'));

        $updatedFolder->setAttribute('s3_path', $newS3Path);

        $this->subtreeRelocator->relocate(
            folderRepository: $this->folderRepository,
            fileRepository: $this->fileRepository,
            cloudStorage: $this->cloudStorage,
            oldS3Path: $oldS3Path,
            newS3Path: $newS3Path,
            subtreeFolderIds: $subtreeFolderIds,
        );

        $this->cacheInvalidator->clear();

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'archive',
            event: ActivityEvent::UPDATED->value,
            description: "تم تحديث اسم مجلد الأرشيف تلقائياً من ({$oldFolderName}) إلى ({$updatedFolder->name}) تبعاً لتحديث اسم القسم.",
            subject: $updatedFolder,
            causer: $actor,
            properties: [
                'department_id' => $departmentId,
                'old_name' => $oldFolderName,
                'new_name' => $updatedFolder->name,
                'old_s3_path' => $oldS3Path,
                'new_s3_path' => $newS3Path,
                'auto_synced' => true,
            ],
        ));

        return $updatedFolder;
    }
}
