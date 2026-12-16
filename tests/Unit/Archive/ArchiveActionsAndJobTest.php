<?php

namespace Tests\Unit\Archive;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Application\Actions\ConfirmPresignedUploadsAction;
use App\Modules\Archive\Application\Actions\CreateFolderAction;
use App\Modules\Archive\Application\Actions\GeneratePresignedUploadUrlsAction;
use App\Modules\Archive\Application\Actions\ListFilesAction;
use App\Modules\Archive\Application\Actions\ListFoldersAction;
use App\Modules\Archive\Application\Actions\MoveFilesAction;
use App\Modules\Archive\Application\Actions\MoveFolderAction;
use App\Modules\Archive\Application\Actions\UpdateFileAction;
use App\Modules\Archive\Application\Actions\UpdateFolderAction;
use App\Modules\Archive\Application\DTOs\ConfirmArchiveFileItemDTO;
use App\Modules\Archive\Application\DTOs\ConfirmArchiveUploadsDTO;
use App\Modules\Archive\Application\DTOs\CreateFolderDTO;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Archive\Application\DTOs\FolderFilterDTO;
use App\Modules\Archive\Application\DTOs\MoveFilesDTO;
use App\Modules\Archive\Application\DTOs\MoveFolderDTO;
use App\Modules\Archive\Application\DTOs\PresignArchiveFileItemDTO;
use App\Modules\Archive\Application\DTOs\PresignArchiveUploadsDTO;
use App\Modules\Archive\Application\DTOs\UpdateFileDTO;
use App\Modules\Archive\Application\DTOs\UpdateFolderDTO;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveObjectNotUploadedException;
use App\Modules\Archive\Domain\Exceptions\DuplicateFileNameException;
use App\Modules\Archive\Domain\Exceptions\DuplicateFolderNameException;
use App\Modules\Archive\Domain\Exceptions\InvalidArchiveStorageKeyException;
use App\Modules\Archive\Domain\Exceptions\InvalidFileExtensionChangeException;
use App\Modules\Archive\Domain\Exceptions\InvalidFileMoveTargetException;
use App\Modules\Archive\Domain\Exceptions\InvalidFolderMoveTargetException;
use App\Modules\Archive\Domain\Exceptions\ProtectedArchiveFolderException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Modules\Identity\Domain\Enums\SystemRole;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;
use Spatie\Permission\Models\Role;

class ArchiveActionsAndJobTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    /**
     * @param  list<int>  $activeDepartmentIds
     */
    private function departmentMember(int $id, array $activeDepartmentIds): User
    {
        $user = new User;
        $user->exists = true;
        $user->forceFill(['id' => $id, 'name' => 'سالم']);
        $user->setRelation('roles', collect());
        $user->setRelation('departments', collect(array_map(static function (int $deptId): Department {
            $department = new Department;
            $department->forceFill(['id' => $deptId, 'name' => "قسم {$deptId}", 'is_active' => true]);

            return $department;
        }, $activeDepartmentIds)));

        return $user;
    }

    public function test_create_folder_rejects_parent_or_department_outside_actor_active_departments(): void
    {
        $root = new Folder;
        $root->forceFill(['id' => 1, 'name' => 'wadi-alain-archive', 'parent_id' => null, 'department_id' => null]);

        $otherDeptFolder = new Folder;
        $otherDeptFolder->forceFill(['id' => 20, 'name' => 'قسم المالية', 'parent_id' => 1, 'department_id' => 9]);

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $cloudStorage->shouldReceive('rootFolder')->twice()->andReturn('wadi-alain-archive');
        $folderRepo->shouldReceive('findRootFolder')->twice()->andReturn($root);
        $folderRepo->shouldReceive('findById')->once()->with(20)->andReturn($otherDeptFolder);
        $folderRepo->shouldNotReceive('create');

        $action = new CreateFolderAction($folderRepo, $cloudStorage, $logger, $cache);
        $actor = $this->departmentMember(3, [4]);

        // 1. Parent belongs to another department
        try {
            $action->execute(new CreateFolderDTO(name: 'تجربة', departmentId: null, parentId: 20), $actor);
            $this->fail('Expected 403 when creating inside another department folder');
        } catch (UnauthorizedDepartmentFolderAccessException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // 2. Top-level folder explicitly assigned to another department
        $this->expectException(UnauthorizedDepartmentFolderAccessException::class);
        $action->execute(new CreateFolderDTO(name: 'تجربة', departmentId: 9, parentId: null), $actor);
    }

    public function test_create_top_level_folder_attaches_parent_id_to_root_archive_folder(): void
    {
        $actor = $this->departmentMember(3, [5]);

        $root = new Folder;
        $root->forceFill(['id' => 1, 'name' => 'wadi-alain-archive', 'department_id' => null, 'parent_id' => null]);

        $created = new Folder;
        $created->forceFill(['id' => 2, 'name' => 'قسم الاعلام', 'department_id' => 5, 'parent_id' => 1, 'created_by' => 3]);

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $cloudStorage->shouldReceive('rootFolder')->once()->andReturn('wadi-alain-archive');
        $folderRepo->shouldReceive('findRootFolder')->once()->with('wadi-alain-archive')->andReturn($root);
        $folderRepo->shouldReceive('existsSiblingWithName')->once()->with('قسم الاعلام', 1)->andReturn(false);
        $folderRepo->shouldReceive('resolveAncestorChain')->once()->with($root)->andReturn([
            ['id' => 1, 'name' => 'wadi-alain-archive'],
        ]);

        $cloudStorage->shouldReceive('ensureFolderOnCloud')
            ->once()
            ->with(['wadi-alain-archive', 'قسم الاعلام'])
            ->andReturn('wadi-alain-archive/قسم-الاعلام');

        $folderRepo->shouldReceive('create')
            ->once()
            ->with([
                'name' => 'قسم الاعلام',
                'department_id' => 5,
                'parent_id' => 1,
                'created_by' => 3,
            ])
            ->andReturn($created);

        $cache->shouldReceive('clear')->once();
        $logger->shouldReceive('record')->once();

        $result = (new CreateFolderAction($folderRepo, $cloudStorage, $logger, $cache))
            ->execute(new CreateFolderDTO(name: 'قسم الاعلام', departmentId: 5, parentId: null), $actor);

        $this->assertSame(1, $result->parent_id);
        $this->assertSame('wadi-alain-archive/قسم-الاعلام', $result->getAttribute('s3_path'));
    }

    public function test_create_subfolder_inherits_parent_department_and_creates_s3_directory(): void
    {
        $actor = $this->departmentMember(3, [4]);

        $root = new Folder;
        $root->forceFill(['id' => 1, 'name' => 'wadi-alain-archive', 'department_id' => null, 'parent_id' => null]);

        $parent = new Folder;
        $parent->forceFill(['id' => 10, 'name' => 'العقود', 'department_id' => 4, 'parent_id' => 1]);

        $created = new Folder;
        $created->forceFill(['id' => 11, 'name' => '2026', 'department_id' => 4, 'parent_id' => 10, 'created_by' => 3]);

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $cloudStorage->shouldReceive('rootFolder')->once()->andReturn('wadi-alain-archive');
        $folderRepo->shouldReceive('findRootFolder')->once()->with('wadi-alain-archive')->andReturn($root);

        $folderRepo->shouldReceive('findById')->once()->with(10)->andReturn($parent);
        $folderRepo->shouldReceive('existsSiblingWithName')->once()->with('2026', 10)->andReturn(false);
        $folderRepo->shouldReceive('resolveAncestorChain')->once()->with($parent)->andReturn([
            ['id' => 1, 'name' => 'wadi-alain-archive'],
            ['id' => 10, 'name' => 'العقود'],
        ]);

        $cloudStorage->shouldReceive('ensureFolderOnCloud')
            ->once()
            ->with(['wadi-alain-archive', 'العقود', '2026'])
            ->andReturn('wadi-alain-archive/العقود/2026');

        $folderRepo->shouldReceive('create')
            ->once()
            ->with([
                'name' => '2026',
                'department_id' => 4,
                'parent_id' => 10,
                'created_by' => 3,
            ])
            ->andReturn($created);

        $cache->shouldReceive('clear')->once();
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(static fn (RecordActivityDTO $dto): bool => $dto->logName === 'archive'
                && $dto->event === 'created'
                && $dto->properties['s3_path'] === 'wadi-alain-archive/العقود/2026'));

        $result = (new CreateFolderAction($folderRepo, $cloudStorage, $logger, $cache))
            ->execute(new CreateFolderDTO(name: '2026', departmentId: null, parentId: 10), $actor);

        $this->assertSame(11, $result->id);
        $this->assertSame('wadi-alain-archive/العقود/2026', $result->getAttribute('s3_path'));
    }

    public function test_create_folder_rejects_duplicate_sibling_name(): void
    {
        $root = new Folder;
        $root->forceFill(['id' => 1, 'name' => 'wadi-alain-archive', 'parent_id' => null]);

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $cloudStorage->shouldReceive('rootFolder')->once()->andReturn('wadi-alain-archive');
        $folderRepo->shouldReceive('findRootFolder')->once()->with('wadi-alain-archive')->andReturn($root);
        $folderRepo->shouldReceive('existsSiblingWithName')->once()->with('التقارير', 1)->andReturn(true);

        $this->expectException(DuplicateFolderNameException::class);
        $this->expectExceptionCode(409);

        (new CreateFolderAction($folderRepo, $cloudStorage, $logger, $cache))
            ->execute(new CreateFolderDTO(name: 'التقارير'));
    }

    public function test_generate_presigned_upload_urls_and_confirm_uploads_actions(): void
    {
        $uploader = $this->departmentMember(2, [4]);

        $folder = new Folder;
        $folder->forceFill(['id' => 10, 'name' => 'العقود', 'department_id' => 4, 'parent_id' => 1]);

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        // 1. Presign returns signed PUT URL without touching DB
        $folderRepo->shouldReceive('findById')->once()->with(10)->andReturn($folder);
        $folderRepo->shouldReceive('resolveAncestorChain')->once()->with($folder)->andReturn([
            ['id' => 1, 'name' => 'wadi-alain-archive'],
            ['id' => 10, 'name' => 'العقود'],
        ]);
        $cloudStorage->shouldReceive('buildFolderS3Path')
            ->once()
            ->with(['wadi-alain-archive', 'العقود'])
            ->andReturn('wadi-alain-archive/العقود');
        $cloudStorage->shouldNotReceive('ensureFolderOnCloud');
        $cloudStorage->shouldReceive('bucketName')->once()->andReturn('wadi-bucket');
        $cloudStorage->shouldReceive('generateFileStorageKey')
            ->once()
            ->with(['wadi-alain-archive', 'العقود'], 'pdf')
            ->andReturn('wadi-alain-archive/العقود/uuid.pdf');
        $cloudStorage->shouldReceive('temporaryUploadUrl')
            ->once()
            ->with('wadi-alain-archive/العقود/uuid.pdf', 'application/pdf')
            ->andReturn([
                'url' => 'https://wadi-bucket.s3.amazonaws.com/wadi-alain-archive/%D8%A7%D9%84%D8%B9%D9%82%D9%88%D8%AF/uuid.pdf?sig=1',
                'headers' => ['Content-Type' => 'application/pdf'],
                'expires_in_seconds' => 900,
                'expires_at' => '2026-12-09T22:30:00+00:00',
            ]);
        $fileRepo->shouldNotReceive('create');

        $presigned = (new GeneratePresignedUploadUrlsAction($folderRepo, $cloudStorage))
            ->execute(new PresignArchiveUploadsDTO(
                folderId: 10,
                files: [new PresignArchiveFileItemDTO('contract.pdf', 'application/pdf', 2048)],
            ), $uploader);

        $this->assertSame('wadi-alain-archive/العقود/uuid.pdf', $presigned['files'][0]['storage_key']);
        $this->assertSame('PUT', $presigned['files'][0]['method']);

        // 2. Confirm rejects storage_key outside folder prefix
        $confirmAction = new ConfirmPresignedUploadsAction($folderRepo, $fileRepo, $cloudStorage, $logger, $cache);

        $folderRepo->shouldReceive('findById')->once()->with(10)->andReturn($folder);
        $folderRepo->shouldReceive('resolveAncestorChain')->once()->with($folder)->andReturn([
            ['id' => 1, 'name' => 'wadi-alain-archive'],
            ['id' => 10, 'name' => 'العقود'],
        ]);
        $cloudStorage->shouldReceive('buildFolderS3Path')
            ->once()
            ->with(['wadi-alain-archive', 'العقود'])
            ->andReturn('wadi-alain-archive/العقود');
        $cloudStorage->shouldReceive('bucketName')->once()->andReturn('wadi-bucket');

        try {
            $confirmAction->execute(new ConfirmArchiveUploadsDTO(
                folderId: 10,
                files: [new ConfirmArchiveFileItemDTO('other-folder/uuid.pdf', 'contract.pdf', 'application/pdf', 1024)],
            ), $uploader);
            $this->fail('Expected InvalidArchiveStorageKeyException');
        } catch (InvalidArchiveStorageKeyException $e) {
            $this->assertSame(422, $e->getCode());
        }

        // 3. Confirm rejects when object is missing on S3
        $folderRepo->shouldReceive('findById')->once()->with(10)->andReturn($folder);
        $folderRepo->shouldReceive('resolveAncestorChain')->once()->with($folder)->andReturn([
            ['id' => 1, 'name' => 'wadi-alain-archive'],
            ['id' => 10, 'name' => 'العقود'],
        ]);
        $cloudStorage->shouldReceive('buildFolderS3Path')
            ->once()
            ->with(['wadi-alain-archive', 'العقود'])
            ->andReturn('wadi-alain-archive/العقود');
        $cloudStorage->shouldReceive('bucketName')->once()->andReturn('wadi-bucket');
        $fileRepo->shouldReceive('existsByStorageKey')->once()->with('wadi-alain-archive/العقود/uuid.pdf')->andReturn(false);
        $cloudStorage->shouldReceive('inspectCloudObjects')
            ->once()
            ->with(['wadi-alain-archive/العقود/uuid.pdf'])
            ->andReturn([
                'wadi-alain-archive/العقود/uuid.pdf' => [
                    'exists' => false,
                    'size' => 0,
                    'mime_type' => null,
                ],
            ]);

        try {
            $confirmAction->execute(new ConfirmArchiveUploadsDTO(
                folderId: 10,
                files: [new ConfirmArchiveFileItemDTO('wadi-alain-archive/العقود/uuid.pdf', 'contract.pdf', 'application/pdf', 1024)],
            ), $uploader);
            $this->fail('Expected ArchiveObjectNotUploadedException');
        } catch (ArchiveObjectNotUploadedException $e) {
            $this->assertSame(422, $e->getCode());
        }

        // 4. Valid confirm verifies S3 size, saves DB record as uploaded, clears cache, logs archive activity
        $savedFile = new File;
        $savedFile->forceFill([
            'id' => 55,
            'original_name' => 'contract.pdf',
            'storage_key' => 'wadi-alain-archive/العقود/uuid.pdf',
            'bucket' => 'wadi-bucket',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'status' => File::STATUS_UPLOADED,
            'size' => 4096,
            'folder_id' => 10,
            'uploaded_by' => 2,
        ]);

        $folderRepo->shouldReceive('findById')->once()->with(10)->andReturn($folder);
        $folderRepo->shouldReceive('resolveAncestorChain')->once()->with($folder)->andReturn([
            ['id' => 1, 'name' => 'wadi-alain-archive'],
            ['id' => 10, 'name' => 'العقود'],
        ]);
        $cloudStorage->shouldReceive('buildFolderS3Path')
            ->once()
            ->with(['wadi-alain-archive', 'العقود'])
            ->andReturn('wadi-alain-archive/العقود');
        $cloudStorage->shouldReceive('bucketName')->once()->andReturn('wadi-bucket');
        $fileRepo->shouldReceive('existsByStorageKey')->once()->with('wadi-alain-archive/العقود/uuid.pdf')->andReturn(false);
        $cloudStorage->shouldReceive('inspectCloudObjects')
            ->once()
            ->with(['wadi-alain-archive/العقود/uuid.pdf'])
            ->andReturn([
                'wadi-alain-archive/العقود/uuid.pdf' => [
                    'exists' => true,
                    'size' => 4096,
                    'mime_type' => 'application/pdf',
                ],
            ]);
        $fileRepo->shouldReceive('create')
            ->once()
            ->with([
                'original_name' => 'contract.pdf',
                'storage_key' => 'wadi-alain-archive/العقود/uuid.pdf',
                'bucket' => 'wadi-bucket',
                'mime_type' => 'application/pdf',
                'extension' => 'pdf',
                'status' => File::STATUS_UPLOADED,
                'size' => 4096,
                'folder_id' => 10,
                'uploaded_by' => 2,
            ])
            ->andReturn($savedFile);
        $fileRepo->shouldReceive('findById')->once()->with(55)->andReturn($savedFile);
        $cache->shouldReceive('clear')->once();
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(static fn (RecordActivityDTO $dto): bool => $dto->logName === 'archive'
                && $dto->event === 'archived'));

        $confirmed = $confirmAction->execute(new ConfirmArchiveUploadsDTO(
            folderId: 10,
            files: [new ConfirmArchiveFileItemDTO('wadi-alain-archive/العقود/uuid.pdf', 'contract.pdf', 'application/pdf', 1024)],
        ), $uploader);

        $this->assertCount(1, $confirmed);
        $this->assertSame(4096, $confirmed->first()->size);
        $this->assertSame(File::STATUS_UPLOADED, $confirmed->first()->status);
    }

    public function test_move_folder_action_protects_root_and_department_folders_and_prevents_cycles(): void
    {
        $root = new Folder;
        $root->forceFill(['id' => 1, 'name' => 'wadi-alain-archive', 'parent_id' => null, 'department_id' => null]);

        $deptFolder = new Folder;
        $deptFolder->forceFill(['id' => 2, 'name' => 'قسم المالية', 'parent_id' => 1, 'department_id' => 10]);

        $subFolder = new Folder;
        $subFolder->forceFill(['id' => 3, 'name' => 'عقود', 'parent_id' => 2, 'department_id' => 10]);

        $childFolder = new Folder;
        $childFolder->forceFill(['id' => 4, 'name' => '2026', 'parent_id' => 3, 'department_id' => 10]);

        $dept = new Department;
        $dept->forceFill(['id' => 10, 'name' => 'قسم المالية', 'is_active' => true]);

        $deptActor = new User;
        $deptActor->exists = true;
        $deptActor->forceFill(['id' => 7, 'name' => 'موظف المالية']);
        $deptActor->setRelation('roles', collect());
        $deptActor->setRelation('departments', collect([$dept]));

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $cloudStorage->shouldReceive('rootFolder')->times(3)->andReturn('wadi-alain-archive');
        $folderRepo->shouldReceive('findRootFolder')->times(3)->with('wadi-alain-archive')->andReturn($root);

        $action = new MoveFolderAction($folderRepo, $fileRepo, $cloudStorage, $logger, $cache);

        // 1. Cannot move Root Folder
        $folderRepo->shouldReceive('findById')->once()->with(1)->andReturn($root);
        try {
            $action->execute(new MoveFolderDTO(folderId: 1, targetParentId: 2), $deptActor);
            $this->fail('Expected ProtectedArchiveFolderException for root folder');
        } catch (ProtectedArchiveFolderException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // 2. Cannot move Department Main Folder
        $folderRepo->shouldReceive('findById')->once()->with(2)->andReturn($deptFolder);
        try {
            $action->execute(new MoveFolderDTO(folderId: 2, targetParentId: null), $deptActor);
            $this->fail('Expected ProtectedArchiveFolderException for department main folder');
        } catch (ProtectedArchiveFolderException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // 3. Cannot move folder into its own descendant
        $folderRepo->shouldReceive('findById')->once()->with(3)->andReturn($subFolder);
        $folderRepo->shouldReceive('findById')->once()->with(4)->andReturn($childFolder);
        $folderRepo->shouldReceive('collectSubtreeFolderIds')->once()->with(3)->andReturn([3, 4]);

        $this->expectException(InvalidFolderMoveTargetException::class);
        $this->expectExceptionCode(422);

        $action->execute(new MoveFolderDTO(folderId: 3, targetParentId: 4), $deptActor);
    }

    public function test_update_folder_action_enforces_non_super_admin_restrictions_and_allows_super_admin_on_root(): void
    {
        $root = new Folder;
        $root->forceFill(['id' => 1, 'name' => 'wadi-alain-archive', 'parent_id' => null, 'department_id' => null]);

        $deptFolder = new Folder;
        $deptFolder->forceFill(['id' => 2, 'name' => 'قسم المالية', 'parent_id' => 1, 'department_id' => 10]);

        $subFolder = new Folder;
        $subFolder->forceFill(['id' => 3, 'name' => 'عقود', 'parent_id' => 2, 'department_id' => 10]);

        $otherDeptSubFolder = new Folder;
        $otherDeptSubFolder->forceFill(['id' => 4, 'name' => 'ملفات سرية', 'parent_id' => 9, 'department_id' => 20]);

        $dept = new Department;
        $dept->forceFill(['id' => 10, 'name' => 'قسم المالية', 'is_active' => true]);

        $deptActor = new User;
        $deptActor->exists = true;
        $deptActor->forceFill(['id' => 7, 'name' => 'موظف المالية']);
        $deptActor->setRelation('roles', collect());
        $deptActor->setRelation('departments', collect([$dept]));

        /** @var Role $superAdminRole */
        $superAdminRole = (new \ReflectionClass(Role::class))->newInstanceWithoutConstructor();
        $superAdminRole->setRawAttributes(['name' => SystemRole::SUPER_ADMIN->value]);

        $superAdmin = new User;
        $superAdmin->exists = true;
        $superAdmin->forceFill(['id' => 1, 'name' => 'مدير النظام']);
        $superAdmin->setRelation('roles', collect([$superAdminRole]));

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $cloudStorage->shouldReceive('rootFolder')->times(5)->andReturn('wadi-alain-archive');
        $folderRepo->shouldReceive('findRootFolder')->times(5)->with('wadi-alain-archive')->andReturn($root);

        $action = new UpdateFolderAction($folderRepo, $fileRepo, $cloudStorage, $logger, $cache);

        // 1. Non-super-admin cannot update Root Folder (409)
        $folderRepo->shouldReceive('findById')->once()->with(1)->andReturn($root);
        try {
            $action->execute(new UpdateFolderDTO(folderId: 1, name: 'new-root'), $deptActor);
            $this->fail('Expected ProtectedArchiveFolderException for root folder');
        } catch (ProtectedArchiveFolderException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // 2. Non-super-admin cannot update Department Main Folder (409)
        $folderRepo->shouldReceive('findById')->once()->with(2)->andReturn($deptFolder);
        try {
            $action->execute(new UpdateFolderDTO(folderId: 2, name: 'قسم جديد'), $deptActor);
            $this->fail('Expected ProtectedArchiveFolderException for department main folder');
        } catch (ProtectedArchiveFolderException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // 3. Non-super-admin cannot update another department's subfolder (403)
        $folderRepo->shouldReceive('findById')->once()->with(4)->andReturn($otherDeptSubFolder);
        try {
            $action->execute(new UpdateFolderDTO(folderId: 4, name: 'اسم معدل'), $deptActor);
            $this->fail('Expected UnauthorizedDepartmentFolderAccessException for other department folder');
        } catch (UnauthorizedDepartmentFolderAccessException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // 4. Super Admin CAN update Root Folder (checks sibling with parent_id = null)
        $renamedRoot = new Folder;
        $renamedRoot->forceFill(['id' => 1, 'name' => 'main-org-archive', 'parent_id' => null, 'department_id' => null]);

        $folderRepo->shouldReceive('findById')->once()->with(1)->andReturn($root);
        $folderRepo->shouldReceive('existsSiblingWithName')->once()->with('main-org-archive', null, 1)->andReturn(false);
        $folderRepo->shouldReceive('collectSubtreeFolderIds')->once()->with(1)->andReturn([1]);
        $fileRepo->shouldReceive('hasInFlightUploadsInFolders')->once()->with([1])->andReturn(false);
        $folderRepo->shouldReceive('resolveAncestorChain')->once()->with($root)->andReturn([['id' => 1, 'name' => 'wadi-alain-archive']]);
        $cloudStorage->shouldReceive('buildFolderS3Path')->once()->with(['wadi-alain-archive'])->andReturn('wadi-alain-archive');
        $folderRepo->shouldReceive('updateName')->once()->with($root, 'main-org-archive')->andReturn($renamedRoot);
        $folderRepo->shouldReceive('resolveAncestorChain')->once()->with($renamedRoot)->andReturn([['id' => 1, 'name' => 'main-org-archive']]);
        $cloudStorage->shouldReceive('buildFolderS3Path')->once()->with(['main-org-archive'])->andReturn('main-org-archive');
        $cloudStorage->shouldReceive('isCloudConfigured')->once()->andReturn(false);
        $cache->shouldReceive('clear')->once();
        $logger->shouldReceive('record')->once();

        $updatedRoot = $action->execute(new UpdateFolderDTO(folderId: 1, name: 'main-org-archive'), $superAdmin);
        $this->assertSame('main-org-archive', $updatedRoot->name);

        // 5. Non-super-admin in own department reaches duplicate sibling check
        $folderRepo->shouldReceive('findById')->once()->with(3)->andReturn($subFolder);
        $folderRepo->shouldReceive('existsSiblingWithName')->once()->with('فواتير', 2, 3)->andReturn(true);

        $this->expectException(DuplicateFolderNameException::class);
        $this->expectExceptionCode(409);

        $action->execute(new UpdateFolderDTO(folderId: 3, name: 'فواتير'), $deptActor);
    }

    public function test_archive_folder_access_guard_allows_general_folders_and_own_active_department_only(): void
    {
        $guard = new ArchiveFolderAccessGuard;

        $root = new Folder;
        $root->forceFill(['id' => 1, 'name' => 'wadi-alain-archive', 'parent_id' => null, 'department_id' => null]);

        $generalFolder = new Folder;
        $generalFolder->forceFill(['id' => 5, 'name' => 'أرشيف عام', 'parent_id' => 1, 'department_id' => null]);

        $anotherGeneralFolder = new Folder;
        $anotherGeneralFolder->forceFill(['id' => 6, 'name' => 'لوائح عامة', 'parent_id' => 1, 'department_id' => null]);

        $ownDeptFolder = new Folder;
        $ownDeptFolder->forceFill(['id' => 10, 'name' => 'قسم الموارد', 'parent_id' => 1, 'department_id' => 1]);

        $ownSubFolder = new Folder;
        $ownSubFolder->forceFill(['id' => 11, 'name' => 'عقود', 'parent_id' => 10, 'department_id' => 1]);

        $otherDeptFolder = new Folder;
        $otherDeptFolder->forceFill(['id' => 20, 'name' => 'قسم المالية', 'parent_id' => 1, 'department_id' => 2]);

        $dept = new Department;
        $dept->forceFill(['id' => 1, 'name' => 'قسم الموارد', 'is_active' => true]);

        $employee = new User;
        $employee->exists = true;
        $employee->forceFill(['id' => 9]);
        $employee->setRelation('roles', collect());
        $employee->setRelation('departments', collect([$dept]));

        // Allowed: update general folder, move within own department / to Root / to General Folder, and move General Folders to Root / General
        $guard->assertCanUpdateFolder($employee, $generalFolder, $root);
        $guard->assertCanMoveFolder($employee, $ownSubFolder, $ownDeptFolder, $root);
        $guard->assertCanMoveFolder($employee, $ownSubFolder, $root, $root);
        $guard->assertCanMoveFolder($employee, $ownSubFolder, $generalFolder, $root);
        $guard->assertCanMoveFolder($employee, $generalFolder, $anotherGeneralFolder, $root);

        // Forbidden: move into another department
        try {
            $guard->assertCanMoveFolder($employee, $ownSubFolder, $otherDeptFolder, $root);
            $this->fail('Expected 403 when moving to another department');
        } catch (UnauthorizedDepartmentFolderAccessException $e) {
            $this->assertSame(403, $e->getCode());
        }

        try {
            $guard->assertCanMoveFolder($employee, $generalFolder, $otherDeptFolder, $root);
            $this->fail('Expected 403 when moving a general folder to another department');
        } catch (UnauthorizedDepartmentFolderAccessException $e) {
            $this->assertSame(403, $e->getCode());
        }
    }

    public function test_update_file_action_preserves_extension_rejects_duplicates_and_enforces_department_scope(): void
    {
        $ownFolder = new Folder;
        $ownFolder->forceFill(['id' => 10, 'name' => 'العقود', 'parent_id' => 1, 'department_id' => 4]);

        $otherDeptFolder = new Folder;
        $otherDeptFolder->forceFill(['id' => 20, 'name' => 'المالية', 'parent_id' => 1, 'department_id' => 9]);

        $file = new File;
        $file->forceFill([
            'id' => 50,
            'original_name' => 'contract.pdf',
            'extension' => 'pdf',
            'status' => File::STATUS_UPLOADED,
            'folder_id' => 10,
        ]);
        $file->setRelation('folder', $ownFolder);

        $otherFile = new File;
        $otherFile->forceFill([
            'id' => 51,
            'original_name' => 'budget.pdf',
            'extension' => 'pdf',
            'status' => File::STATUS_UPLOADED,
            'folder_id' => 20,
        ]);
        $otherFile->setRelation('folder', $otherDeptFolder);

        $actor = $this->departmentMember(3, [4]);

        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $action = new UpdateFileAction($fileRepo, $logger, $cache);

        // 1. Other department file -> 403
        $fileRepo->shouldReceive('findById')->once()->with(51)->andReturn($otherFile);
        try {
            $action->execute(new UpdateFileDTO(fileId: 51, originalName: 'new.pdf'), $actor);
            $this->fail('Expected 403 for file in other department');
        } catch (UnauthorizedDepartmentFolderAccessException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // 2. Changing extension -> 422
        $fileRepo->shouldReceive('findById')->once()->with(50)->andReturn($file);
        try {
            $action->execute(new UpdateFileDTO(fileId: 50, originalName: 'contract.docx'), $actor);
            $this->fail('Expected 422 when changing file extension');
        } catch (InvalidFileExtensionChangeException $e) {
            $this->assertSame(422, $e->getCode());
        }

        // 3. Preserves .pdf when extension is omitted + rejects duplicate in same folder -> 409
        $fileRepo->shouldReceive('findById')->once()->with(50)->andReturn($file);
        $fileRepo->shouldReceive('existsWithNameInFolder')->once()->with('existing.pdf', 10, 50)->andReturn(true);
        try {
            $action->execute(new UpdateFileDTO(fileId: 50, originalName: 'existing'), $actor);
            $this->fail('Expected 409 on duplicate file name');
        } catch (DuplicateFileNameException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // 4. Valid rename omitting extension -> appends .pdf automatically, clears cache, logs activity
        $renamed = clone $file;
        $renamed->forceFill(['original_name' => 'عقد 2026.pdf']);

        $fileRepo->shouldReceive('findById')->once()->with(50)->andReturn($file);
        $fileRepo->shouldReceive('existsWithNameInFolder')->once()->with('عقد 2026.pdf', 10, 50)->andReturn(false);
        $fileRepo->shouldReceive('updateOriginalName')->once()->with($file, 'عقد 2026.pdf')->andReturn($renamed);
        $cache->shouldReceive('clear')->once();
        $logger->shouldReceive('record')->once()->with(Mockery::on(static fn (RecordActivityDTO $dto): bool => $dto->logName === 'archive' && $dto->event === 'updated'));

        $result = $action->execute(new UpdateFileDTO(fileId: 50, originalName: 'عقد 2026'), $actor);
        $this->assertSame('عقد 2026.pdf', $result->original_name);
    }

    public function test_move_files_action_relocates_objects_and_thumbnails_synchronously_and_validates_target(): void
    {
        $root = new Folder;
        $root->forceFill(['id' => 1, 'name' => 'wadi-alain-archive', 'parent_id' => null, 'department_id' => null]);

        $sourceFolder = new Folder;
        $sourceFolder->forceFill(['id' => 10, 'name' => 'العقود', 'parent_id' => 1, 'department_id' => 4]);

        $targetFolder = new Folder;
        $targetFolder->forceFill(['id' => 11, 'name' => 'الأرشيف', 'parent_id' => 1, 'department_id' => 4]);

        $otherDeptFolder = new Folder;
        $otherDeptFolder->forceFill(['id' => 20, 'name' => 'المالية', 'parent_id' => 1, 'department_id' => 9]);

        $imageFile = new File;
        $imageFile->forceFill([
            'id' => 60,
            'original_name' => 'scan.jpg',
            'extension' => 'jpg',
            'status' => File::STATUS_UPLOADED,
            'folder_id' => 10,
            'storage_key' => 'wadi-alain-archive/العقود/uuid-1.jpg',
            'thumbnail_key' => 'wadi-alain-archive/العقود/thumbnails/uuid-1.webp',
        ]);
        $imageFile->setRelation('folder', $sourceFolder);

        $actor = $this->departmentMember(3, [4]);

        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $action = new MoveFilesAction($fileRepo, $folderRepo, $cloudStorage, $logger, $cache);

        // 1. Forbidden target department -> 403
        $cloudStorage->shouldReceive('rootFolder')->times(3)->andReturn('wadi-alain-archive');
        $folderRepo->shouldReceive('findRootFolder')->times(3)->with('wadi-alain-archive')->andReturn($root);

        $folderRepo->shouldReceive('findById')->once()->with(20)->andReturn($otherDeptFolder);
        $fileRepo->shouldReceive('findById')->once()->with(60)->andReturn($imageFile);

        try {
            $action->execute(new MoveFilesDTO(fileIds: [60], targetFolderId: 20), $actor);
            $this->fail('Expected 403 for unauthorized target folder');
        } catch (UnauthorizedDepartmentFolderAccessException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // 2. Same folder -> 422
        $folderRepo->shouldReceive('findById')->once()->with(10)->andReturn($sourceFolder);
        $fileRepo->shouldReceive('findById')->once()->with(60)->andReturn($imageFile);

        try {
            $action->execute(new MoveFilesDTO(fileIds: [60], targetFolderId: 10), $actor);
            $this->fail('Expected 422 when moving into same folder');
        } catch (InvalidFileMoveTargetException $e) {
            $this->assertSame(422, $e->getCode());
        }

        // 3. Valid move relocates both storage_key and thumbnail_key on S3 synchronously and updates DB
        $movedFile = clone $imageFile;
        $movedFile->forceFill([
            'folder_id' => 11,
            'storage_key' => 'wadi-alain-archive/الأرشيف/uuid-1.jpg',
            'thumbnail_key' => 'wadi-alain-archive/الأرشيف/thumbnails/uuid-1.webp',
        ]);

        $folderRepo->shouldReceive('findById')->once()->with(11)->andReturn($targetFolder);
        $fileRepo->shouldReceive('findById')->once()->with(60)->andReturn($imageFile);
        $fileRepo->shouldReceive('existsWithNameInFolder')->once()->with('scan.jpg', 11, 60)->andReturn(false);
        $folderRepo->shouldReceive('resolveAncestorChain')->once()->with($targetFolder)->andReturn([
            ['id' => 1, 'name' => 'wadi-alain-archive'],
            ['id' => 11, 'name' => 'الأرشيف'],
        ]);
        $cloudStorage->shouldReceive('isCloudConfigured')->once()->andReturn(true);
        $cloudStorage->shouldReceive('ensureFolderOnCloud')->once()->with(['wadi-alain-archive', 'الأرشيف'])->andReturn('wadi-alain-archive/الأرشيف');
        $cloudStorage->shouldReceive('generateThumbnailStorageKey')
            ->once()
            ->with('wadi-alain-archive/الأرشيف/uuid-1.jpg')
            ->andReturn('wadi-alain-archive/الأرشيف/thumbnails/uuid-1.webp');
        $cloudStorage->shouldReceive('moveObjectOnCloud')
            ->once()
            ->with('wadi-alain-archive/العقود/uuid-1.jpg', 'wadi-alain-archive/الأرشيف/uuid-1.jpg');
        $cloudStorage->shouldReceive('moveObjectOnCloud')
            ->once()
            ->with('wadi-alain-archive/العقود/thumbnails/uuid-1.webp', 'wadi-alain-archive/الأرشيف/thumbnails/uuid-1.webp');
        $fileRepo->shouldReceive('moveFile')
            ->once()
            ->with(
                $imageFile,
                11,
                'wadi-alain-archive/الأرشيف/uuid-1.jpg',
                'wadi-alain-archive/الأرشيف/thumbnails/uuid-1.webp',
            )
            ->andReturn($movedFile);
        $cache->shouldReceive('clear')->once();
        $logger->shouldReceive('record')->once();

        $results = $action->execute(new MoveFilesDTO(fileIds: [60], targetFolderId: 11), $actor);
        $this->assertCount(1, $results);
        $this->assertSame('wadi-alain-archive/الأرشيف/uuid-1.jpg', $results->first()->storage_key);
    }

    public function test_confirm_inspects_multiple_files_and_thumbnails_in_single_batch_call(): void
    {
        $uploader = $this->departmentMember(2, [4]);

        $folder = new Folder;
        $folder->forceFill([
            'id' => 10,
            'name' => 'العقود',
            'parent_id' => 1,
            'department_id' => 4,
        ]);

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $confirmAction = new ConfirmPresignedUploadsAction($folderRepo, $fileRepo, $cloudStorage, $logger, $cache);

        $folderRepo->shouldReceive('findById')->once()->with(10)->andReturn($folder);
        $folderRepo->shouldReceive('resolveAncestorChain')->once()->with($folder)->andReturn([
            ['id' => 1, 'name' => 'wadi-alain-archive'],
            ['id' => 10, 'name' => 'العقود'],
        ]);
        $cloudStorage->shouldReceive('buildFolderS3Path')
            ->once()
            ->with(['wadi-alain-archive', 'العقود'])
            ->andReturn('wadi-alain-archive/العقود');
        $cloudStorage->shouldReceive('bucketName')->once()->andReturn('wadi-bucket');

        $imgKey = 'wadi-alain-archive/العقود/photo.png';
        $thumbKey = 'wadi-alain-archive/العقود/thumbnails/photo.webp';
        $pdfKey = 'wadi-alain-archive/العقود/doc.pdf';

        $fileRepo->shouldReceive('existsByStorageKey')->once()->with($imgKey)->andReturn(false);
        $fileRepo->shouldReceive('existsByStorageKey')->once()->with($pdfKey)->andReturn(false);

        $cloudStorage->shouldNotReceive('existsOnCloud');
        $cloudStorage->shouldNotReceive('cloudObjectSize');
        $cloudStorage->shouldNotReceive('cloudObjectMimeType');

        $cloudStorage->shouldReceive('inspectCloudObjects')
            ->once()
            ->with([$imgKey, $thumbKey, $pdfKey])
            ->andReturn([
                $imgKey => ['exists' => true, 'size' => 2048, 'mime_type' => 'image/png'],
                $thumbKey => ['exists' => false, 'size' => 0, 'mime_type' => null],
                $pdfKey => ['exists' => true, 'size' => 8192, 'mime_type' => 'application/pdf'],
            ]);

        $savedImg = new File;
        $savedImg->forceFill([
            'id' => 70,
            'original_name' => 'photo.png',
            'storage_key' => $imgKey,
            'thumbnail_key' => null,
            'bucket' => 'wadi-bucket',
            'mime_type' => 'image/png',
            'extension' => 'png',
            'status' => File::STATUS_UPLOADED,
            'size' => 2048,
            'folder_id' => 10,
            'uploaded_by' => 2,
        ]);

        $savedPdf = new File;
        $savedPdf->forceFill([
            'id' => 71,
            'original_name' => 'doc.pdf',
            'storage_key' => $pdfKey,
            'thumbnail_key' => null,
            'bucket' => 'wadi-bucket',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'status' => File::STATUS_UPLOADED,
            'size' => 8192,
            'folder_id' => 10,
            'uploaded_by' => 2,
        ]);

        $fileRepo->shouldReceive('create')
            ->once()
            ->with([
                'original_name' => 'photo.png',
                'storage_key' => $imgKey,
                'bucket' => 'wadi-bucket',
                'mime_type' => 'image/png',
                'extension' => 'png',
                'status' => File::STATUS_UPLOADED,
                'size' => 2048,
                'folder_id' => 10,
                'uploaded_by' => 2,
            ])
            ->andReturn($savedImg);

        $fileRepo->shouldReceive('create')
            ->once()
            ->with([
                'original_name' => 'doc.pdf',
                'storage_key' => $pdfKey,
                'bucket' => 'wadi-bucket',
                'mime_type' => 'application/pdf',
                'extension' => 'pdf',
                'status' => File::STATUS_UPLOADED,
                'size' => 8192,
                'folder_id' => 10,
                'uploaded_by' => 2,
            ])
            ->andReturn($savedPdf);

        $fileRepo->shouldReceive('findById')->once()->with(70)->andReturn($savedImg);
        $fileRepo->shouldReceive('findById')->once()->with(71)->andReturn($savedPdf);
        $cache->shouldReceive('clear')->once();
        $logger->shouldReceive('record')->twice();

        $confirmed = $confirmAction->execute(new ConfirmArchiveUploadsDTO(
            folderId: 10,
            files: [
                new ConfirmArchiveFileItemDTO($imgKey, 'photo.png', 'image/png', 2048, $thumbKey),
                new ConfirmArchiveFileItemDTO($pdfKey, 'doc.pdf', null, 8192),
            ],
        ), $uploader);

        $this->assertCount(2, $confirmed);
        $this->assertNull($confirmed[0]->thumbnail_key);
        $this->assertSame('application/pdf', $confirmed[1]->mime_type);
        $this->assertSame(8192, $confirmed[1]->size);
    }

    public function test_list_folders_and_list_files_actions_enrich_full_paths_and_breadcrumbs(): void
    {
        $actor = $this->departmentMember(5, [3]);

        $root = new Folder;
        $root->forceFill(['id' => 1, 'name' => 'wadi-alain-archive', 'parent_id' => null, 'department_id' => null]);

        $deptMain = new Folder;
        $deptMain->forceFill(['id' => 2, 'name' => 'الموارد البشرية', 'parent_id' => 1, 'department_id' => 3]);

        $subFolder = new Folder;
        $subFolder->forceFill(['id' => 9, 'name' => 'عقود 2026', 'parent_id' => 2, 'department_id' => 3]);

        $file = new File;
        $file->forceFill([
            'id' => 44,
            'original_name' => 'contract.pdf',
            'folder_id' => 9,
        ]);

        $folderPaginator = new LengthAwarePaginator([$subFolder], 1, 15);
        $filePaginator = new LengthAwarePaginator([$file], 1, 15);

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);

        $cloudStorage->shouldReceive('rootFolder')->once()->andReturn('wadi-alain-archive');
        $folderRepo->shouldReceive('findRootFolder')->once()->with('wadi-alain-archive')->andReturn($root);
        $folderRepo->shouldReceive('paginate')
            ->once()
            ->with(Mockery::on(static fn (FolderFilterDTO $f): bool => $f->search === 'عقود'
                && $f->allLevels === true
                && $f->excludeFolderId === 1))
            ->andReturn($folderPaginator);

        $parentChain = [
            ['id' => 1, 'name' => 'wadi-alain-archive'],
            ['id' => 2, 'name' => 'الموارد البشرية'],
        ];
        $folderRepo->shouldReceive('resolveAncestorChainsByIds')
            ->once()
            ->with([2])
            ->andReturn([2 => $parentChain]);

        $cloudStorage->shouldReceive('buildFolderS3Path')
            ->once()
            ->with(['wadi-alain-archive', 'الموارد البشرية', 'عقود 2026'])
            ->andReturn('wadi-alain-archive/الموارد-البشرية/عقود-2026');

        $listFolders = new ListFoldersAction($folderRepo, $cloudStorage);
        $foldersResult = $listFolders->execute(FolderFilterDTO::fromArray(['search' => 'عقود']), $actor);

        $this->assertSame('wadi-alain-archive/الموارد البشرية/عقود 2026', $subFolder->getAttribute('path'));
        $this->assertSame('wadi-alain-archive/الموارد-البشرية/عقود-2026', $subFolder->getAttribute('s3_path'));
        $this->assertSame([
            ['id' => 1, 'name' => 'wadi-alain-archive'],
            ['id' => 2, 'name' => 'الموارد البشرية'],
            ['id' => 9, 'name' => 'عقود 2026'],
        ], $subFolder->getAttribute('breadcrumbs'));
        $this->assertSame(1, $foldersResult['paginator']->total());

        $fileRepo->shouldReceive('paginate')
            ->once()
            ->with(Mockery::on(static fn (FileFilterDTO $f): bool => $f->search === 'contract'
                && $f->accessibleDepartmentIds === [3]))
            ->andReturn($filePaginator);

        $fileFolderChain = [
            ['id' => 1, 'name' => 'wadi-alain-archive'],
            ['id' => 2, 'name' => 'الموارد البشرية'],
            ['id' => 9, 'name' => 'عقود 2026'],
        ];
        $folderRepo->shouldReceive('resolveAncestorChainsByIds')
            ->once()
            ->with([9])
            ->andReturn([9 => $fileFolderChain]);

        $listFiles = new ListFilesAction($fileRepo, $folderRepo);
        $filesResult = $listFiles->execute(FileFilterDTO::fromArray(['search' => 'contract']), $actor);

        $this->assertSame('wadi-alain-archive/الموارد البشرية/عقود 2026/contract.pdf', $file->getAttribute('path'));
        $this->assertSame('wadi-alain-archive/الموارد البشرية/عقود 2026', $file->getAttribute('folder_path'));
        $this->assertSame($fileFolderChain, $file->getAttribute('breadcrumbs'));
        $this->assertSame(1, $filesResult->total());
    }
}
