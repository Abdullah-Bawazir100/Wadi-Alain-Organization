<?php

namespace Tests\Unit\Archive;

use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Application\Actions\CreateFolderAction;
use App\Modules\Archive\Application\DTOs\CreateFolderDTO;
use App\Modules\Archive\Application\Jobs\UploadArchiveFileToS3Job;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\DuplicateFolderNameException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class ArchiveActionsAndJobTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_create_top_level_folder_attaches_parent_id_to_root_archive_folder(): void
    {
        $actor = new User;
        $actor->forceFill(['id' => 3, 'name' => 'سالم']);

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
        $actor = new User;
        $actor->forceFill(['id' => 3, 'name' => 'سالم']);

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

    public function test_upload_archive_file_to_s3_job_streams_to_cloud_updates_status_and_cleans_staging(): void
    {
        $uploader = new User;
        $uploader->forceFill(['id' => 2, 'name' => 'أحمد']);

        $file = new File;
        $file->forceFill([
            'id' => 55,
            'original_name' => 'contract.pdf',
            'storage_key' => 'wadi-alain-archive/العقود/uuid.pdf',
            'bucket' => 'wadi-bucket',
            'mime_type' => 'application/pdf',
            'status' => File::STATUS_PENDING,
            'size' => 1024,
            'folder_id' => 10,
            'uploaded_by' => 2,
        ]);
        $file->setRelation('uploader', $uploader);

        $uploadedFile = clone $file;
        $uploadedFile->forceFill(['status' => File::STATUS_UPLOADED]);
        $uploadedFile->setRelation('uploader', $uploader);

        $fileRepo = Mockery::mock(FileRepositoryInterface::class);
        $cloudStorage = Mockery::mock(ArchiveCloudStorageInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $fileRepo->shouldReceive('findById')->once()->with(55)->andReturn($file);
        $fileRepo->shouldReceive('updateStatus')->once()->with(55, File::STATUS_UPLOADING)->andReturn($file);

        $cloudStorage->shouldReceive('uploadStagedFileToCloud')
            ->once()
            ->with('archive-staging/temp.pdf', 'wadi-alain-archive/العقود/uuid.pdf', 'application/pdf');

        $fileRepo->shouldReceive('updateStatus')->once()->with(55, File::STATUS_UPLOADED)->andReturn($uploadedFile);
        $cloudStorage->shouldReceive('deleteStagedFile')->once()->with('archive-staging/temp.pdf');
        $cache->shouldReceive('clear')->once();
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(static fn (RecordActivityDTO $dto): bool => $dto->logName === 'archive'
                && $dto->event === 'archived'));

        $job = new UploadArchiveFileToS3Job(fileId: 55, stagedPath: 'archive-staging/temp.pdf');
        $job->handle($fileRepo, $cloudStorage, $logger, $cache);
    }
}
