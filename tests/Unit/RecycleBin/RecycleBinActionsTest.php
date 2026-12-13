<?php

namespace Tests\Unit\RecycleBin;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Application\Actions\SoftDeleteFoldersAction;
use App\Modules\Archive\Application\DTOs\SoftDeleteFoldersDTO;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\FolderHasContentsException;
use App\Modules\Archive\Domain\Exceptions\ProtectedArchiveFolderException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\RecycleBin\Application\Actions\ForceDeleteFilesAction;
use App\Modules\RecycleBin\Application\Actions\ForceDeleteFoldersAction;
use App\Modules\RecycleBin\Application\Actions\GetRecycleBinStatsAction;
use App\Modules\RecycleBin\Application\Actions\RestoreFoldersAction;
use App\Modules\RecycleBin\Application\DTOs\ForceDeleteItemsDTO;
use App\Modules\RecycleBin\Application\DTOs\RecycleBinDepartmentStatsDTO;
use App\Modules\RecycleBin\Application\DTOs\RecycleBinFileTypesStatsDTO;
use App\Modules\RecycleBin\Application\DTOs\RecycleBinStatsDTO;
use App\Modules\RecycleBin\Application\DTOs\RestoreFoldersDTO;
use App\Modules\RecycleBin\Application\Services\RecycleBinSupportService;
use App\Modules\RecycleBin\Domain\Exceptions\RestoreConflictException;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class RecycleBinActionsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    /**
     * @param  list<int>  $activeDepartmentIds
     */
    private function departmentMember(int $id, array $activeDepartmentIds): User
    {
        $user = new User;
        $user->exists = true;
        $user->forceFill(['id' => $id, 'name' => 'موظف']);
        $user->setRelation('roles', collect());
        $user->setRelation('departments', collect(array_map(static function (int $deptId): Department {
            $dept = new Department;
            $dept->exists = true;
            $dept->forceFill(['id' => $deptId, 'name' => "قسم {$deptId}", 'is_active' => true]);

            return $dept;
        }, $activeDepartmentIds)));

        return $user;
    }

    private function fakeFolder(int $id, string $name, ?int $parentId = 1, ?int $departmentId = null, bool $trashed = false): Folder
    {
        $folder = new Folder;
        $folder->exists = true;
        $folder->setRawAttributes([
            'id' => $id,
            'name' => $name,
            'parent_id' => $parentId,
            'department_id' => $departmentId,
            'deleted_at' => $trashed ? '2026-12-10 12:00:00' : null,
            'deleted_with_parent' => false,
        ]);

        return $folder;
    }

    public function test_soft_delete_folders_protects_root_and_department_main_folders(): void
    {
        $root = $this->fakeFolder(1, 'wadi-alain-archive', null, null);
        $deptMain = $this->fakeFolder(2, 'قسم المالية', 1, 5);

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $folderRepo->shouldReceive('findRootFolder')->with('wadi-alain-archive')->andReturn($root);
        $folderRepo->shouldReceive('findById')->with(1)->andReturn($root);
        $folderRepo->shouldReceive('findById')->with(2)->andReturn($deptMain);

        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $cloud = Mockery::mock(ArchiveCloudStorageInterface::class);
        $cloud->shouldReceive('rootFolder')->andReturn('wadi-alain-archive');
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $action = new SoftDeleteFoldersAction($folderRepo, $fileRepo, $cloud, $logger, $cache);

        try {
            $action->execute(new SoftDeleteFoldersDTO([1]));
            $this->fail('Expected root folder protection exception.');
        } catch (ProtectedArchiveFolderException $e) {
            $this->assertSame('PROTECTED_ARCHIVE_FOLDER', $e->errors()['code']);
        }

        $this->expectException(ProtectedArchiveFolderException::class);
        $action->execute(new SoftDeleteFoldersDTO([2]));
    }

    public function test_soft_delete_folders_denies_other_department_and_deduplicates_nested_selection(): void
    {
        $root = $this->fakeFolder(1, 'wadi-alain-archive', null, null);
        $hrSub = $this->fakeFolder(10, 'عقود', 2, 1);
        $hrChild = $this->fakeFolder(11, '2026', 10, 1);
        $financeSub = $this->fakeFolder(20, 'فواتير', 3, 2);

        $hrMember = $this->departmentMember(50, [1]);

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $folderRepo->shouldReceive('findRootFolder')->andReturn($root);
        $folderRepo->shouldReceive('findById')->with(20)->andReturn($financeSub);
        $folderRepo->shouldReceive('findById')->with(10)->andReturn($hrSub);
        $folderRepo->shouldReceive('findById')->with(11)->andReturn($hrChild);
        $folderRepo->shouldReceive('collectSubtreeFolderIds')->with(10)->twice()->andReturn([10, 11]);
        $folderRepo->shouldReceive('collectSubtreeFolderIds')->with(11)->twice()->andReturn([11]);
        $folderRepo->shouldReceive('softDeleteSubtree')
            ->once()
            ->with($hrSub, [10, 11], 50)
            ->andReturn(['deleted_subfolders_count' => 1, 'deleted_files_count' => 3]);

        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $fileRepo->shouldReceive('hasInFlightUploadsInFolders')->andReturn(false);
        $fileRepo->shouldReceive('countFilesInFolders')->with([10, 11])->once()->andReturn(3);

        $cloud = Mockery::mock(ArchiveCloudStorageInterface::class);
        $cloud->shouldReceive('rootFolder')->andReturn('wadi-alain-archive');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')->once();

        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);
        $cache->shouldReceive('clear')->once();

        $action = new SoftDeleteFoldersAction($folderRepo, $fileRepo, $cloud, $logger, $cache);

        // Unauthorized on Finance folder
        try {
            $action->execute(new SoftDeleteFoldersDTO([20]), $hrMember);
            $this->fail('Expected department authorization exception.');
        } catch (UnauthorizedDepartmentFolderAccessException) {
            // Expected
        }

        // Non-empty folder deletion without confirmation returns 409 requires_confirmation
        try {
            $action->execute(new SoftDeleteFoldersDTO([10, 11]), $hrMember);
            $this->fail('Expected folder has contents confirmation exception.');
        } catch (FolderHasContentsException $e) {
            $this->assertSame('FOLDER_HAS_CONTENTS', $e->errors()['code']);
            $this->assertTrue($e->errors()['requires_confirmation']);
            $this->assertSame(1, $e->errors()['subfolders_count']);
            $this->assertSame(3, $e->errors()['files_count']);
        }

        // Batch containing both parent (10) and descendant (11) with confirm=true calls softDeleteSubtree only once for parent 10
        $result = $action->execute(new SoftDeleteFoldersDTO([10, 11], confirm: true), $hrMember);

        $this->assertSame(1, $result['deleted_folders_count']);
        $this->assertSame(1, $result['deleted_subfolders_count']);
        $this->assertSame(3, $result['deleted_files_count']);
        $this->assertSame([10], $result['folder_ids']);
    }

    public function test_restore_folders_rejects_duplicate_name_when_on_conflict_is_fail(): void
    {
        $root = $this->fakeFolder(1, 'wadi-alain-archive', null, null);
        $trashedFolder = $this->fakeFolder(15, 'تقارير', 1, null, true);

        $recycleRepo = Mockery::mock(RecycleBinRepositoryInterface::class);
        $recycleRepo->shouldReceive('findTrashedFolderById')->with(15)->once()->andReturn($trashedFolder);
        $recycleRepo->shouldReceive('resolveAncestorModels')->with($trashedFolder)->andReturn([$root, $trashedFolder]);
        $recycleRepo->shouldNotReceive('restoreFolder');

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $folderRepo->shouldReceive('existsSiblingWithName')->with('تقارير', 1, 15)->andReturn(true);

        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $cloud = Mockery::mock(ArchiveCloudStorageInterface::class);
        $cloud->shouldReceive('isCloudConfigured')->andReturn(false);

        $support = new RecycleBinSupportService($recycleRepo, $folderRepo, $fileRepo, $cloud);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $action = new RestoreFoldersAction($recycleRepo, $folderRepo, $cloud, $support, $logger, $cache);

        $this->expectException(RestoreConflictException::class);
        $action->execute(new RestoreFoldersDTO([15], true, RestoreFoldersDTO::CONFLICT_FAIL));
    }

    public function test_force_delete_folders_purges_s3_before_db_and_aborts_db_if_s3_fails(): void
    {
        $root = $this->fakeFolder(1, 'wadi-alain-archive', null, null);
        $trashedParent = $this->fakeFolder(30, 'أرشيف قديم', 1, null, true);
        $file = new File;
        $file->exists = true;
        $file->setRawAttributes([
            'id' => 99,
            'original_name' => 'scan.jpg',
            'storage_key' => 'wadi-alain-archive/أرشيف-قديم/uuid.jpg',
            'thumbnail_key' => 'wadi-alain-archive/أرشيف-قديم/thumbnails/uuid.webp',
            'folder_id' => 30,
            'deleted_at' => '2026-12-10 12:00:00',
        ]);

        $recycleRepo = Mockery::mock(RecycleBinRepositoryInterface::class);
        $recycleRepo->shouldReceive('findTrashedFolderById')->with(30)->once()->andReturn($trashedParent);
        $recycleRepo->shouldReceive('collectAllDescendantFolderIdsBottomUp')->with(30)->once()->andReturn([31, 30]);
        $recycleRepo->shouldReceive('resolveAncestorModels')->with($trashedParent)->andReturn([$root, $trashedParent]);
        $recycleRepo->shouldReceive('getAllFilesInFoldersWithTrashed')->with([31, 30])->once()->andReturn(collect([$file]));
        $recycleRepo->shouldNotReceive('forceDeleteFoldersAndFiles');

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $folderRepo->shouldReceive('findRootFolder')->andReturn($root);
        $fileRepo = Mockery::mock(FileRepositoryInterface::class);

        $cloud = Mockery::mock(ArchiveCloudStorageInterface::class);
        $cloud->shouldReceive('rootFolder')->andReturn('wadi-alain-archive');
        $cloud->shouldReceive('buildFolderS3Path')->andReturn('wadi-alain-archive/أرشيف-قديم');
        $cloud->shouldReceive('isCloudConfigured')->andReturn(true);
        $cloud->shouldReceive('deleteObjectsOnCloud')
            ->once()
            ->with(['wadi-alain-archive/أرشيف-قديم/uuid.jpg', 'wadi-alain-archive/أرشيف-قديم/thumbnails/uuid.webp'])
            ->andThrow(new ArchiveStorageException('S3 failure'));

        $support = new RecycleBinSupportService($recycleRepo, $folderRepo, $fileRepo, $cloud);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $action = new ForceDeleteFoldersAction($recycleRepo, $folderRepo, $cloud, $support, $logger, $cache);

        $this->expectException(ArchiveStorageException::class);
        $action->execute(new ForceDeleteItemsDTO([30]));
    }

    public function test_force_delete_files_purges_original_and_thumbnail_on_s3_then_removes_db_rows(): void
    {
        $file = new File;
        $file->exists = true;
        $file->setRawAttributes([
            'id' => 77,
            'original_name' => 'photo.png',
            'storage_key' => 'wadi-alain-archive/عام/abc.png',
            'thumbnail_key' => 'wadi-alain-archive/عام/thumbnails/abc.webp',
            'folder_id' => 5,
            'deleted_at' => '2026-12-10 12:00:00',
        ]);

        $recycleRepo = Mockery::mock(RecycleBinRepositoryInterface::class);
        $recycleRepo->shouldReceive('findTrashedFileById')->with(77)->once()->andReturn($file);
        $recycleRepo->shouldReceive('forceDeleteFiles')->once()->with([77]);

        $cloud = Mockery::mock(ArchiveCloudStorageInterface::class);
        $cloud->shouldReceive('isCloudConfigured')->andReturn(true);
        $cloud->shouldReceive('deleteObjectsOnCloud')
            ->once()
            ->with(['wadi-alain-archive/عام/abc.png', 'wadi-alain-archive/عام/thumbnails/abc.webp']);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')->once();

        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);
        $cache->shouldReceive('clear')->once();

        $action = new ForceDeleteFilesAction($recycleRepo, $cloud, $logger, $cache);
        $result = $action->execute(new ForceDeleteItemsDTO([77]));

        $this->assertSame(1, $result['deleted_count']);
        $this->assertSame([77], $result['file_ids']);
    }

    public function test_get_recycle_bin_stats_action_scopes_by_actor_departments(): void
    {
        $hrMember = $this->departmentMember(50, [1, 3]);
        $expected = new RecycleBinStatsDTO(
            deletedFoldersCount: 4,
            deletedFilesCount: 6,
            totalDeletedCount: 10,
            reclaimableSizeBytes: 2097152,
            fileTypes: new RecycleBinFileTypesStatsDTO(
                pdfCount: 2,
                pdfSizeBytes: 1048576,
                wordCount: 1,
                wordSizeBytes: 524288,
                excelCount: 1,
                excelSizeBytes: 262144,
                imagesAndOthersCount: 2,
                imagesAndOthersSizeBytes: 262144,
            ),
            byDepartment: [
                new RecycleBinDepartmentStatsDTO(
                    departmentId: 1,
                    departmentName: 'الموارد البشرية',
                    isActive: true,
                    isGeneral: false,
                    deletedFoldersCount: 4,
                    deletedFilesCount: 5,
                    reclaimableSizeBytes: 2000000,
                ),
                new RecycleBinDepartmentStatsDTO(
                    departmentId: null,
                    departmentName: 'المجلدات العامة',
                    isActive: true,
                    isGeneral: true,
                    deletedFoldersCount: 0,
                    deletedFilesCount: 1,
                    reclaimableSizeBytes: 97152,
                ),
            ],
        );

        $recycleRepo = Mockery::mock(RecycleBinRepositoryInterface::class);
        $recycleRepo->shouldReceive('getStats')
            ->once()
            ->with([1, 3], 1)
            ->andReturn($expected);

        $action = new GetRecycleBinStatsAction($recycleRepo);
        $stats = $action->execute($hrMember, 1);

        $payload = $stats->toArray();
        $this->assertSame(4, $payload['deleted_folders_count']);
        $this->assertSame(6, $payload['deleted_files_count']);
        $this->assertSame(10, $payload['total_deleted_count']);
        $this->assertSame(2097152, $payload['reclaimable_size_bytes']);
        $this->assertSame('2 MB', $payload['reclaimable_size_human']);

        $this->assertSame(2, $payload['file_types']['pdf']['count']);
        $this->assertSame('1 MB', $payload['file_types']['pdf']['size_human']);
        $this->assertSame(1, $payload['file_types']['word']['count']);
        $this->assertSame(1, $payload['file_types']['excel']['count']);
        $this->assertSame(2, $payload['file_types']['images_and_others']['count']);

        $this->assertCount(2, $payload['by_department']);
        $this->assertSame('الموارد البشرية', $payload['by_department'][0]['department_name']);
        $this->assertSame(9, $payload['by_department'][0]['total_deleted_count']);
        $this->assertTrue($payload['by_department'][1]['is_general']);
    }
}
