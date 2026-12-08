<?php

namespace Tests\Feature\Archive;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Modules\Archive\Application\Jobs\UploadArchiveFileToS3Job;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\ArchiveRootFolderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ArchiveApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_experimental_s3_test_routes_have_been_removed(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/s3-test/files')->assertNotFound();
        $this->postJson('/api/v1/s3-test/upload', [])->assertNotFound();
    }

    public function test_archive_root_folder_seeder_creates_root_folder_in_db_and_s3_and_adopts_orphan_folders(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        // Pre-existing top-level folder created before seeder ran (parent_id = null)
        $orphan = Folder::query()->create([
            'name' => 'قسم الاعلام',
            'parent_id' => null,
        ]);

        $this->seed([
            AdminUserSeeder::class,
            ArchiveRootFolderSeeder::class,
        ]);

        $root = Folder::query()
            ->whereNull('parent_id')
            ->where('name', 'wadi-alain-archive')
            ->first();

        $this->assertNotNull($root);
        $this->assertNotNull($root->created_by);
        $this->assertContains('wadi-alain-archive', Storage::disk('s3')->allDirectories());

        // Pre-existing orphan folder now automatically points to the seeded root folder!
        $this->assertSame($root->id, $orphan->fresh()->parent_id);

        // Re-running seeder is completely idempotent (no duplicate root folders)
        $this->seed(ArchiveRootFolderSeeder::class);
        $this->assertSame(1, Folder::query()->whereNull('parent_id')->count());
    }

    public function test_creating_new_department_automatically_opens_archive_folder_and_preserves_general_folders(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $admin = $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        // 1. Creating a new department automatically opens its archive folder in DB + AWS S3
        $deptRes = $this->postJson('/api/v1/departments', [
            'name' => 'قسم الإعلام والعلاقات',
            'description' => 'إدارة الإعلام المؤسسي',
        ])->assertCreated()
            ->assertJsonPath('message', 'تم إنشاء القسم وفتح المجلد الخاص به في الأرشيف بنجاح.');

        $departmentId = (int) $deptRes->json('data.id');

        $deptFolder = Folder::query()
            ->where('department_id', $departmentId)
            ->where('parent_id', $rootFolder->id)
            ->first();

        $this->assertNotNull($deptFolder);
        $this->assertSame('قسم الإعلام والعلاقات', $deptFolder->name);
        $this->assertSame($admin->id, $deptFolder->created_by);
        $this->assertContains('wadi-alain-archive/قسم-الإعلام-والعلاقات', Storage::disk('s3')->allDirectories());

        // Both department creation and archive folder creation are recorded in activity_logs
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'departments',
            'event' => 'created',
            'subject_id' => $departmentId,
            'description' => 'تم إنشاء القسم (قسم الإعلام والعلاقات) وفتح المجلد الخاص به في الأرشيف.',
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'archive',
            'event' => 'created',
            'subject_id' => $deptFolder->id,
            'description' => 'تم إنشاء مجلد الأرشيف (قسم الإعلام والعلاقات) الخاص بالقسم (قسم الإعلام والعلاقات).',
        ]);

        // 2. General folder created manually without department_id continues working as before
        $generalRes = $this->postJson('/api/v1/archive/folders', [
            'name' => 'اللوائح والنماذج العامة',
        ])->assertCreated()
            ->assertJsonPath('data.department_id', null)
            ->assertJsonPath('data.parent_id', $rootFolder->id);

        $this->assertContains('wadi-alain-archive/اللوائح-والنماذج-العامة', Storage::disk('s3')->allDirectories());
        $this->assertNull(Folder::findOrFail($generalRes->json('data.id'))->department_id);

        // 3. If a general folder already existed with the same name as a newly created department, it links department_id cleanly
        $preExistingGeneral = $this->postJson('/api/v1/archive/folders', [
            'name' => 'قسم الشؤون القانونية',
        ])->assertCreated()->json('data.id');

        $legalDeptId = (int) $this->postJson('/api/v1/departments', [
            'name' => 'قسم الشؤون القانونية',
        ])->assertCreated()->json('data.id');

        $this->assertSame($legalDeptId, Folder::findOrFail($preExistingGeneral)->department_id);
        $this->assertSame(
            1,
            Folder::query()->where('parent_id', $rootFolder->id)->where('name', 'قسم الشؤون القانونية')->count()
        );
    }

    public function test_can_create_nested_folders_under_s3_root_folder_and_browse_folder_details(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $department = Department::factory()->active()->create(['name' => 'قسم الموارد البشرية']);

        // 1. Create top-level archive folder -> creates root wadi-alain-archive row (parent_id=null) and sets parent_id to root's id!
        $topFolderRes = $this->postJson('/api/v1/archive/folders', [
            'name' => 'ملفات الموظفين',
            'department_id' => $department->id,
        ]);

        $rootDbFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->first();
        $this->assertNotNull($rootDbFolder);

        $topFolderRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'ملفات الموظفين')
            ->assertJsonPath('data.department_id', $department->id)
            ->assertJsonPath('data.parent_id', $rootDbFolder->id)
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/ملفات-الموظفين');

        $rootFolderId = (int) $topFolderRes->json('data.id');
        $this->assertContains('wadi-alain-archive/ملفات-الموظفين', Storage::disk('s3')->allDirectories());

        // 2. Duplicate folder name at the same root level is rejected with 409
        $this->postJson('/api/v1/archive/folders', [
            'name' => 'ملفات الموظفين',
        ])->assertStatus(409)
            ->assertJsonPath('errors.code', 'DUPLICATE_FOLDER_NAME');

        // 3. Create subfolder inside top folder -> automatically inherits department_id and nests on S3
        $subFolderRes = $this->postJson('/api/v1/archive/folders', [
            'name' => 'عقود 2026',
            'parent_id' => $rootFolderId,
        ]);

        $subFolderRes->assertCreated()
            ->assertJsonPath('data.parent_id', $rootFolderId)
            ->assertJsonPath('data.department_id', $department->id)
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/ملفات-الموظفين/عقود-2026');

        $subFolderId = (int) $subFolderRes->json('data.id');
        $this->assertContains('wadi-alain-archive/ملفات-الموظفين/عقود-2026', Storage::disk('s3')->allDirectories());

        // Create a 3rd-level grandchild folder inside subfolder to verify recursive nested display
        $grandChildRes = $this->postJson('/api/v1/archive/folders', [
            'name' => 'عقود الدوام الكامل',
            'parent_id' => $subFolderId,
        ])->assertCreated();
        $grandChildId = (int) $grandChildRes->json('data.id');

        // 4. List top-level folders inside wadi-alain-archive -> includes nested children & grandchildren recursively!
        $this->getJson('/api/v1/archive/folders')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.root_folder.id', $rootDbFolder->id)
            ->assertJsonPath('meta.root_folder.name', 'wadi-alain-archive')
            ->assertJsonPath('data.0.id', $rootFolderId)
            ->assertJsonPath('data.0.parent_id', $rootDbFolder->id)
            ->assertJsonPath('data.0.children_count', 1)
            ->assertJsonPath('data.0.children.0.id', $subFolderId)
            ->assertJsonPath('data.0.children.0.name', 'عقود 2026')
            ->assertJsonPath('data.0.children.0.children.0.id', $grandChildId)
            ->assertJsonPath('data.0.children.0.children.0.name', 'عقود الدوام الكامل')
            ->assertJsonPath('data.0.children.0.children.0.children', []);

        // 5. Show top folder details -> flat FolderResource directly in data (no nested data.folder wrapper)
        $this->getJson("/api/v1/archive/folders/{$rootFolderId}")
            ->assertOk()
            ->assertJsonPath('data.id', $rootFolderId)
            ->assertJsonPath('data.name', 'ملفات الموظفين')
            ->assertJsonMissingPath('data.folder')
            ->assertJsonPath('data.children.0.id', $subFolderId)
            ->assertJsonPath('data.children.0.children.0.id', $grandChildId);

        // 6. Show subfolder details -> returns breadcrumbs starting from wadi-alain-archive root down to current folder
        $this->getJson("/api/v1/archive/folders/{$subFolderId}")
            ->assertOk()
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/ملفات-الموظفين/عقود-2026')
            ->assertJsonPath('data.breadcrumbs.0.id', $rootDbFolder->id)
            ->assertJsonPath('data.breadcrumbs.0.name', 'wadi-alain-archive')
            ->assertJsonPath('data.breadcrumbs.1.id', $rootFolderId)
            ->assertJsonPath('data.breadcrumbs.1.name', 'ملفات الموظفين')
            ->assertJsonPath('data.breadcrumbs.2.id', $subFolderId)
            ->assertJsonPath('data.breadcrumbs.2.name', 'عقود 2026');
    }

    public function test_upload_files_dispatches_queue_jobs_for_single_or_multiple_files_in_files_field(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        Queue::fake();

        $this->actingAsSuperAdmin();

        $folder = Folder::query()->create([
            'name' => 'المراسلات الرسمية',
        ]);

        // 1. Single file passed directly under `files` (non-array UploadedFile)
        $singleResponse = $this->post('/api/v1/archive/files', [
            'folder_id' => $folder->id,
            'files' => UploadedFile::fake()->create('official-letter.pdf', 150, 'application/pdf'),
        ], ['Accept' => 'application/json']);

        $singleResponse->assertCreated()
            ->assertJsonPath('data.uploaded_count', 1)
            ->assertJsonPath('data.files.0.original_name', 'official-letter.pdf')
            ->assertJsonPath('data.files.0.status', File::STATUS_PENDING);

        Queue::assertPushed(UploadArchiveFileToS3Job::class, 1);

        // 2. Multiple files passed as array under `files`
        $multiResponse = $this->post('/api/v1/archive/files', [
            'folder_id' => $folder->id,
            'files' => [
                UploadedFile::fake()->create('attachment-1.pdf', 200, 'application/pdf'),
                UploadedFile::fake()->image('scan-2.png', 400, 400),
            ],
        ], ['Accept' => 'application/json']);

        $multiResponse->assertCreated()
            ->assertJsonPath('data.uploaded_count', 2);

        Queue::assertPushed(UploadArchiveFileToS3Job::class, 3);
    }

    public function test_queued_upload_streams_to_s3_cleans_staging_updates_status_and_supports_listing_and_failure(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        config(['filesystems.archive_root_folder' => 'org-root-archive']);

        $admin = $this->actingAsSuperAdmin();
        $department = Department::factory()->active()->create(['name' => 'قسم المالية']);

        $parentId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'الميزانيات',
            'department_id' => $department->id,
        ])->assertCreated()->json('data.id');

        $childId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'الربع الأول',
            'parent_id' => $parentId,
        ])->assertCreated()->json('data.id');

        // Reject blocked executable file extension (.php)
        $this->post('/api/v1/archive/files', [
            'folder_id' => $childId,
            'files' => UploadedFile::fake()->create('malicious.php', 10, 'application/x-httpd-php'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['files.0']);

        // Upload 2 valid files -> with sync queue in tests, job executes, streams to S3, marks uploaded, cleans staging
        $uploadRes = $this->post('/api/v1/archive/files', [
            'folder_id' => $childId,
            'files' => [
                UploadedFile::fake()->create('budget-2026.pdf', 240, 'application/pdf'),
                UploadedFile::fake()->image('receipt.jpg', 300, 300),
            ],
        ], ['Accept' => 'application/json']);

        $uploadRes->assertCreated()
            ->assertJsonPath('data.uploaded_count', 2)
            ->assertJsonPath('data.files.0.status', File::STATUS_UPLOADED)
            ->assertJsonPath('data.files.1.status', File::STATUS_UPLOADED);

        $firstFileId = (int) $uploadRes->json('data.files.0.id');
        $firstKey = (string) $uploadRes->json('data.files.0.storage_key');

        $this->assertStringStartsWith('org-root-archive/الميزانيات/الربع-الأول/', $firstKey);
        Storage::disk('s3')->assertExists($firstKey);

        // Local staging directory is completely cleaned up after job finishes
        $this->assertSame([], Storage::disk('local')->files('archive-staging'));

        // List & filter files
        $this->getJson("/api/v1/archive/files?folder_id={$childId}&extension=pdf")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $firstFileId)
            ->assertJsonPath('data.0.uploader.id', $admin->id);

        // Show single file details
        $this->getJson("/api/v1/archive/files/{$firstFileId}")
            ->assertOk()
            ->assertJsonPath('data.id', $firstFileId)
            ->assertJsonPath('data.original_name', 'budget-2026.pdf')
            ->assertJsonPath('data.status', File::STATUS_UPLOADED);

        // Folder show endpoint now lists the 2 uploaded files inside it
        $this->getJson("/api/v1/archive/folders/{$childId}")
            ->assertOk()
            ->assertJsonCount(2, 'data.files');

        // Activity log recorded under archive / archived
        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'archive')
                ->where('event', 'archived')
                ->where('subject_id', $firstFileId)
                ->exists()
        );

        // Simulate permanent job failure -> marks file status = failed & cleans staging file
        Storage::disk('local')->put('archive-staging/fail-test.pdf', 'content');
        $failedCandidate = File::query()->create([
            'original_name' => 'broken.pdf',
            'storage_key' => 'org-root-archive/broken.pdf',
            'bucket' => 's3',
            'status' => File::STATUS_UPLOADING,
            'size' => 7,
            'folder_id' => $childId,
            'uploaded_by' => $admin->id,
        ]);

        $job = new UploadArchiveFileToS3Job($failedCandidate->id, 'archive-staging/fail-test.pdf');
        $job->failed(new \RuntimeException('Simulated S3 outage'));

        $this->assertSame(File::STATUS_FAILED, $failedCandidate->fresh()->status);
        Storage::disk('local')->assertMissing('archive-staging/fail-test.pdf');
    }
}
