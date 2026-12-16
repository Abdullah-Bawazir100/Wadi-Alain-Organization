<?php

namespace Tests\Feature\Archive;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\ArchiveRootFolderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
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

    /**
     * Simulate the two-step Pre-Signed URL upload workflow (presign -> direct S3 PUT -> confirm).
     *
     * @return array<string, mixed>
     */
    private function presignAndConfirmFile(
        int $folderId,
        string $originalName,
        string $mimeType = 'application/pdf',
        string $content = 'dummy-archive-file-content',
    ): array {
        $presignRes = $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $folderId,
            'original_name' => $originalName,
            'mime_type' => $mimeType,
            'size' => strlen($content),
        ])->assertOk();

        $storageKey = (string) $presignRes->json('data.files.0.storage_key');

        Storage::disk('s3')->put($storageKey, $content);

        return $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $folderId,
            'storage_key' => $storageKey,
            'original_name' => $originalName,
            'mime_type' => $mimeType,
            'size' => strlen($content),
        ])->assertCreated()->json('data.files.0');
    }

    public function test_old_server_upload_endpoint_is_removed_and_presign_issues_urls_without_saving_db_rows(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        $folder = Folder::query()->create([
            'name' => 'المراسلات الرسمية',
            'parent_id' => $rootFolder->id,
        ]);

        // Legacy POST /api/v1/archive/files route has been removed
        $this->postJson('/api/v1/archive/files', [
            'folder_id' => $folder->id,
        ])->assertStatus(405);

        // 1. Single file presign (flat fields)
        $singleResponse = $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $folder->id,
            'original_name' => 'official-letter.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1500,
        ]);

        $singleResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.folder_id', $folder->id)
            ->assertJsonPath('data.files.0.original_name', 'official-letter.pdf')
            ->assertJsonPath('data.files.0.method', 'PUT')
            ->assertJsonPath('data.files.0.headers.Content-Type', 'application/pdf');

        $this->assertStringStartsWith(
            'wadi-alain-archive/المراسلات-الرسمية/',
            (string) $singleResponse->json('data.files.0.storage_key')
        );
        $this->assertNotEmpty($singleResponse->json('data.files.0.upload_url'));
        $this->assertSame(0, File::query()->count());

        // 2. Multi-file presign (`files` array) -> still no DB rows until confirm endpoint is called
        $multiResponse = $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $folder->id,
            'files' => [
                ['original_name' => 'attachment-1.pdf', 'mime_type' => 'application/pdf', 'size' => 2048],
                ['original_name' => 'scan-2.png', 'mime_type' => 'image/png', 'size' => 4096],
            ],
        ]);

        $multiResponse->assertOk()
            ->assertJsonCount(2, 'data.files');
        $this->assertSame(0, File::query()->count());

        // 3. Multi-file presign also accepts JSON string `files` submitted via form-data
        $this->post('/api/v1/archive/files/presign', [
            'folder_id' => $folder->id,
            'files' => json_encode([
                ['original_name' => 'form-item-1.pdf', 'mime_type' => 'application/pdf'],
            ], JSON_UNESCAPED_UNICODE),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.files.0.original_name', 'form-item-1.pdf');
    }

    public function test_presigned_upload_confirm_verifies_s3_saves_records_and_supports_listing_and_security_guards(): void
    {
        Storage::fake('s3');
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

        // Reject blocked executable file extension (.php) at presign & confirm
        $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $childId,
            'original_name' => 'malicious.php',
            'mime_type' => 'application/x-httpd-php',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['files.0.original_name']);

        // 1. Request pre-signed upload URLs for 2 valid files
        $presignRes = $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $childId,
            'files' => [
                ['original_name' => 'budget-2026.pdf', 'mime_type' => 'application/pdf', 'size' => 240],
                ['original_name' => 'receipt.jpg', 'mime_type' => 'image/jpeg', 'size' => 300],
            ],
        ])->assertOk();

        $firstKey = (string) $presignRes->json('data.files.0.storage_key');
        $secondKey = (string) $presignRes->json('data.files.1.storage_key');

        $this->assertStringStartsWith('org-root-archive/الميزانيات/الربع-الأول/', $firstKey);

        // Confirm fails with 422 if files were NOT uploaded to S3 yet
        $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $childId,
            'files' => [
                ['storage_key' => $firstKey, 'original_name' => 'budget-2026.pdf', 'mime_type' => 'application/pdf'],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('errors.code', 'ARCHIVE_OBJECT_NOT_UPLOADED');

        // Confirm rejects storage_key belonging to another folder path
        $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $parentId,
            'storage_key' => $firstKey,
            'original_name' => 'budget-2026.pdf',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.code', 'INVALID_ARCHIVE_STORAGE_KEY');

        // 2. Client uploads directly to AWS S3 using the signed keys, then calls confirm endpoint
        Storage::disk('s3')->put($firstKey, str_repeat('A', 240));
        Storage::disk('s3')->put($secondKey, str_repeat('B', 300));

        $confirmRes = $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $childId,
            'files' => [
                ['storage_key' => $firstKey, 'original_name' => 'budget-2026.pdf', 'mime_type' => 'application/pdf', 'size' => 999999],
                ['storage_key' => $secondKey, 'original_name' => 'receipt.jpg', 'mime_type' => 'image/jpeg', 'size' => 300],
            ],
        ]);

        $confirmRes->assertCreated()
            ->assertJsonPath('data.uploaded_count', 2)
            ->assertJsonPath('data.files.0.status', File::STATUS_UPLOADED)
            ->assertJsonPath('data.files.0.size_bytes', 240)
            ->assertJsonPath('data.files.1.status', File::STATUS_UPLOADED);

        $firstFileId = (int) $confirmRes->json('data.files.0.id');

        // Re-confirming the exact same storage_key is rejected as duplicate (409)
        $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $childId,
            'storage_key' => $firstKey,
            'original_name' => 'budget-2026.pdf',
        ])->assertStatus(409)
            ->assertJsonPath('errors.code', 'DUPLICATE_ARCHIVE_STORAGE_KEY');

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

        // Folder show endpoint lists the 2 uploaded files inside it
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
    }

    public function test_move_folder_protects_root_and_department_folders_resets_department_id_and_relocates_s3_files(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        Queue::fake();
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        // Create two departments (each gets a protected main department folder under root)
        $hrDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم الموارد البشرية'])
            ->assertCreated()
            ->json('data.id');
        $financeDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم المالية'])
            ->assertCreated()
            ->json('data.id');

        $hrFolder = Folder::query()->where('department_id', $hrDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();
        $financeFolder = Folder::query()->where('department_id', $financeDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        // 1. Root folder CANNOT be moved
        $this->patchJson("/api/v1/archive/folders/{$rootFolder->id}/move", [
            'target_parent_id' => $financeFolder->id,
        ])->assertStatus(409)
            ->assertJsonPath('errors.code', 'PROTECTED_ARCHIVE_FOLDER');

        // 2. Department main folder CANNOT be moved
        $this->patchJson("/api/v1/archive/folders/{$hrFolder->id}/move", [
            'target_parent_id' => $rootFolder->id,
        ])->assertStatus(409)
            ->assertJsonPath('errors.code', 'PROTECTED_ARCHIVE_FOLDER');

        // 3. Create a folder by mistake inside HR department folder + a nested subfolder + upload a file
        $mistakenFolderId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'لوائح المؤسسة العامة',
            'parent_id' => $hrFolder->id,
        ])->assertCreated()
            ->assertJsonPath('data.department_id', $hrDeptId)
            ->json('data.id');

        $nestedSubId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'إصدار 2026',
            'parent_id' => $mistakenFolderId,
        ])->assertCreated()
            ->assertJsonPath('data.department_id', $hrDeptId)
            ->json('data.id');

        $uploaded = $this->presignAndConfirmFile($nestedSubId, 'general-policy.pdf');

        $fileId = (int) $uploaded['id'];
        $oldStorageKey = (string) $uploaded['storage_key'];
        $this->assertStringStartsWith('wadi-alain-archive/قسم-الموارد-البشرية/لوائح-المؤسسة-العامة/إصدار-2026/', $oldStorageKey);
        Storage::disk('s3')->assertExists($oldStorageKey);

        // Also upload an image with WebP thumbnail directly inside $mistakenFolderId so we verify full subtree + thumbnails move synchronously without Queue
        $presignImg = $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $mistakenFolderId,
            'original_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 300,
        ])->assertOk();
        $mistakenImgKey = (string) $presignImg->json('data.files.0.storage_key');
        $mistakenThumbKey = (string) $presignImg->json('data.files.0.thumbnail.storage_key');
        Storage::disk('s3')->put($mistakenImgKey, str_repeat('J', 300));
        Storage::disk('s3')->put($mistakenThumbKey, str_repeat('W', 100));

        $mistakenImgId = (int) $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $mistakenFolderId,
            'storage_key' => $mistakenImgKey,
            'thumbnail_key' => $mistakenThumbKey,
            'original_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 300,
        ])->assertCreated()->json('data.files.0.id');

        // 4. Cannot move folder into itself or into its child subfolder (422)
        $this->patchJson("/api/v1/archive/folders/{$mistakenFolderId}/move", [
            'target_parent_id' => $nestedSubId,
        ])->assertUnprocessable()
            ->assertJsonPath('errors.code', 'INVALID_FOLDER_MOVE_TARGET');

        // 5. Move mistaken folder out of HR department to Root Folder (target_parent_id: null) -> department_id becomes NULL recursively!
        $moveToRootRes = $this->patchJson("/api/v1/archive/folders/{$mistakenFolderId}/move", [
            'target_parent_id' => null,
        ]);

        $moveToRootRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $mistakenFolderId)
            ->assertJsonPath('data.parent_id', $rootFolder->id)
            ->assertJsonPath('data.department_id', null)
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/لوائح-المؤسسة-العامة')
            ->assertJsonPath('data.children.0.id', $nestedSubId)
            ->assertJsonPath('data.children.0.department_id', null);

        $this->assertNull(Folder::findOrFail($mistakenFolderId)->department_id);
        $this->assertNull(Folder::findOrFail($nestedSubId)->department_id);

        // File + thumbnail + nested subfolder files on S3 were relocated synchronously (without Queue) and old paths cleaned up!
        Queue::assertNothingPushed();

        $updatedFile = File::findOrFail($fileId);
        $this->assertStringStartsWith('wadi-alain-archive/لوائح-المؤسسة-العامة/إصدار-2026/', $updatedFile->storage_key);
        Storage::disk('s3')->assertExists($updatedFile->storage_key);
        Storage::disk('s3')->assertMissing($oldStorageKey);

        $updatedImg = File::findOrFail($mistakenImgId);
        $this->assertStringStartsWith('wadi-alain-archive/لوائح-المؤسسة-العامة/', $updatedImg->storage_key);
        $this->assertStringStartsWith('wadi-alain-archive/لوائح-المؤسسة-العامة/thumbnails/', (string) $updatedImg->thumbnail_key);
        Storage::disk('s3')->assertExists($updatedImg->storage_key);
        Storage::disk('s3')->assertExists((string) $updatedImg->thumbnail_key);
        Storage::disk('s3')->assertMissing($mistakenImgKey);
        Storage::disk('s3')->assertMissing($mistakenThumbKey);
        $this->assertContains('wadi-alain-archive/لوائح-المؤسسة-العامة/إصدار-2026', Storage::disk('s3')->allDirectories());

        // 6. Move into another General Folder -> department_id remains null
        $generalContainerId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'الأرشيف العام للمؤسسة',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/archive/folders/{$mistakenFolderId}/move", [
            'target_parent_id' => $generalContainerId,
        ])->assertOk()
            ->assertJsonPath('data.parent_id', $generalContainerId)
            ->assertJsonPath('data.department_id', null)
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/الأرشيف-العام-للمؤسسة/لوائح-المؤسسة-العامة');

        // 7. Move into Finance Department folder -> department_id updates to financeDeptId across entire subtree & S3 relocates!
        $this->patchJson("/api/v1/archive/folders/{$mistakenFolderId}/move", [
            'target_parent_id' => $financeFolder->id,
        ])->assertOk()
            ->assertJsonPath('data.parent_id', $financeFolder->id)
            ->assertJsonPath('data.department_id', $financeDeptId)
            ->assertJsonPath('data.children.0.department_id', $financeDeptId)
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/قسم-المالية/لوائح-المؤسسة-العامة');

        $this->assertSame($financeDeptId, Folder::findOrFail($nestedSubId)->department_id);
        $finalFile = File::findOrFail($fileId);
        $this->assertStringStartsWith('wadi-alain-archive/قسم-المالية/لوائح-المؤسسة-العامة/إصدار-2026/', $finalFile->storage_key);
        Storage::disk('s3')->assertExists($finalFile->storage_key);

        // Activity log recorded for folder move
        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'archive')
                ->where('event', 'updated')
                ->where('subject_id', $mistakenFolderId)
                ->exists()
        );
    }

    public function test_super_admin_can_update_any_folder_including_department_and_root_folders_and_relocates_s3_files(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        $deptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم التقنية'])
            ->assertCreated()
            ->json('data.id');
        $deptFolder = Folder::query()->where('department_id', $deptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        // 1. Create two subfolders inside department folder + upload a file in the first one
        $subOneId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'مشاريع قديمة',
            'parent_id' => $deptFolder->id,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/v1/archive/folders', [
            'name' => 'وثائق الأنظمة',
            'parent_id' => $deptFolder->id,
        ])->assertCreated();

        $uploaded = $this->presignAndConfirmFile($subOneId, 'architecture.pdf');

        $fileId = (int) $uploaded['id'];
        $oldKey = (string) $uploaded['storage_key'];
        Storage::disk('s3')->assertExists($oldKey);

        // 2. Rejects renaming to an existing sibling's name
        $this->patchJson("/api/v1/archive/folders/{$subOneId}", [
            'name' => 'وثائق الأنظمة',
        ])->assertStatus(409)
            ->assertJsonPath('errors.code', 'DUPLICATE_FOLDER_NAME');

        // 3. Rename subfolder -> updates DB name, relocates S3 folder & file, deletes old S3 folder, logs activity
        $renameRes = $this->patchJson("/api/v1/archive/folders/{$subOneId}", [
            'name' => 'مشاريع الأنظمة 2026',
        ]);

        $renameRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم تحديث المجلد بنجاح.')
            ->assertJsonPath('data.id', $subOneId)
            ->assertJsonPath('data.name', 'مشاريع الأنظمة 2026')
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/قسم-التقنية/مشاريع-الأنظمة-2026');

        $updatedFile = File::findOrFail($fileId);
        $this->assertStringStartsWith('wadi-alain-archive/قسم-التقنية/مشاريع-الأنظمة-2026/', $updatedFile->storage_key);
        Storage::disk('s3')->assertExists($updatedFile->storage_key);
        Storage::disk('s3')->assertMissing($oldKey);

        // 4. General folder can also be renamed freely by Super Admin
        $generalId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'تعميمات',
        ])->assertCreated()->json('data.id');

        $this->putJson("/api/v1/archive/folders/{$generalId}", [
            'name' => 'التعميمات الإدارية',
        ])->assertOk()
            ->assertJsonPath('data.name', 'التعميمات الإدارية')
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/التعميمات-الإدارية');

        // 5. Super Admin CAN rename Department Main Folder directly
        $prevDeptFileKey = $updatedFile->storage_key;
        $this->putJson("/api/v1/archive/folders/{$deptFolder->id}", [
            'name' => 'مجلد التقنية والابتكار',
        ])->assertOk()
            ->assertJsonPath('data.name', 'مجلد التقنية والابتكار')
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/مجلد-التقنية-والابتكار');

        $afterDeptRenameFile = File::findOrFail($fileId);
        $this->assertStringStartsWith('wadi-alain-archive/مجلد-التقنية-والابتكار/مشاريع-الأنظمة-2026/', $afterDeptRenameFile->storage_key);
        Storage::disk('s3')->assertExists($afterDeptRenameFile->storage_key);
        Storage::disk('s3')->assertMissing($prevDeptFileKey);

        // 6. Super Admin CAN rename the Root Folder itself -> updates S3 root prefix across entire archive!
        $prevRootFileKey = $afterDeptRenameFile->storage_key;
        $this->patchJson("/api/v1/archive/folders/{$rootFolder->id}", [
            'name' => 'wadi-alain-main-archive',
        ])->assertOk()
            ->assertJsonPath('data.id', $rootFolder->id)
            ->assertJsonPath('data.name', 'wadi-alain-main-archive')
            ->assertJsonPath('data.s3_path', 'wadi-alain-main-archive');

        $afterRootRenameFile = File::findOrFail($fileId);
        $this->assertStringStartsWith(
            'wadi-alain-main-archive/مجلد-التقنية-والابتكار/مشاريع-الأنظمة-2026/',
            $afterRootRenameFile->storage_key
        );
        Storage::disk('s3')->assertExists($afterRootRenameFile->storage_key);
        Storage::disk('s3')->assertMissing($prevRootFileKey);

        // Listing folders now reflects the new Root Folder name dynamically
        $this->getJson('/api/v1/archive/folders')
            ->assertOk()
            ->assertJsonPath('meta.root_folder.name', 'wadi-alain-main-archive');

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'archive',
            'event' => 'updated',
            'subject_id' => $subOneId,
            'description' => 'تم تحديث اسم مجلد الأرشيف من (مشاريع قديمة) إلى (مشاريع الأنظمة 2026).',
        ]);
    }

    public function test_non_super_admin_with_permission_can_only_update_and_move_own_department_folders_and_move_to_root(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        // Seed archive structure as Super Admin first
        $superAdmin = $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        $hrDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم الموارد البشرية'])
            ->assertCreated()
            ->json('data.id');
        $financeDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم المالية'])
            ->assertCreated()
            ->json('data.id');

        $hrMainFolder = Folder::query()->where('department_id', $hrDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();
        $financeMainFolder = Folder::query()->where('department_id', $financeDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        $generalFolderId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'الأرشيف العام',
        ])->assertCreated()->json('data.id');

        $hrSubAId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'ملفات التوظيف',
            'parent_id' => $hrMainFolder->id,
        ])->assertCreated()->json('data.id');

        $hrSubBId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'أرشيف الإجازات',
            'parent_id' => $hrMainFolder->id,
        ])->assertCreated()->json('data.id');

        $financeSubId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'سندات الصرف',
            'parent_id' => $financeMainFolder->id,
        ])->assertCreated()->json('data.id');

        // Create HR Employee with archive.view + archive.update-folders permissions (NOT super_admin)
        $hrEmployee = User::withoutEvents(
            fn () => User::factory()->create([
                'is_active' => true,
                'must_change_password' => false,
            ])
        );
        $hrEmployee->departments()->attach($hrDeptId, ['is_active' => true]);
        $hrEmployee->givePermissionTo([
            SystemPermission::ARCHIVE_VIEW->value,
            SystemPermission::ARCHIVE_UPDATE_FOLDERS->value,
        ]);

        // Also create an HR employee WITHOUT archive.update-folders permission
        $hrViewerOnly = User::withoutEvents(
            fn () => User::factory()->create([
                'is_active' => true,
                'must_change_password' => false,
            ])
        );
        $hrViewerOnly->departments()->attach($hrDeptId, ['is_active' => true]);
        $hrViewerOnly->givePermissionTo([SystemPermission::ARCHIVE_VIEW->value]);

        // A. Employee WITHOUT permission is blocked with 403 even on their own department folder
        Sanctum::actingAs($hrViewerOnly, ['*']);
        $this->patchJson("/api/v1/archive/folders/{$hrSubAId}", ['name' => 'تعديل غير مصرح'])
            ->assertForbidden();
        $this->patchJson("/api/v1/archive/folders/{$hrSubAId}/move", ['target_parent_id' => null])
            ->assertForbidden();

        // B. Switch to HR Employee WITH archive.update-folders permission
        Sanctum::actingAs($hrEmployee, ['*']);

        // 1. Blocked from updating Root Folder & Department Main Folder (409)
        $this->patchJson("/api/v1/archive/folders/{$rootFolder->id}", ['name' => 'محاولة تعديل الروت'])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'PROTECTED_ARCHIVE_FOLDER');

        $this->patchJson("/api/v1/archive/folders/{$hrMainFolder->id}", ['name' => 'محاولة تعديل مجلد القسم'])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'PROTECTED_ARCHIVE_FOLDER');

        // 2. Blocked from updating another department's folder (403), while ALLOWED to update General Folders (200)
        $this->patchJson("/api/v1/archive/folders/{$financeSubId}", ['name' => 'محاولة تعديل المالية'])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');

        $this->patchJson("/api/v1/archive/folders/{$generalFolderId}", ['name' => 'الأرشيف العام المحدث'])
            ->assertOk()
            ->assertJsonPath('data.name', 'الأرشيف العام المحدث')
            ->assertJsonPath('data.department_id', null);

        // 3. ALLOWED to update subfolder inside own HR department (200)
        $this->patchJson("/api/v1/archive/folders/{$hrSubAId}", ['name' => 'ملفات التوظيف 2026'])
            ->assertOk()
            ->assertJsonPath('data.name', 'ملفات التوظيف 2026')
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/قسم-الموارد-البشرية/ملفات-التوظيف-2026');

        // 4. Blocked from moving another department's folder (403)
        $this->patchJson("/api/v1/archive/folders/{$financeSubId}/move", ['target_parent_id' => $hrMainFolder->id])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');

        // Blocked from moving a General Folder into another department (403)
        $this->patchJson("/api/v1/archive/folders/{$generalFolderId}/move", ['target_parent_id' => $financeMainFolder->id])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');

        // 5. Blocked from moving own HR subfolder into Finance department (403)
        $this->patchJson("/api/v1/archive/folders/{$hrSubAId}/move", ['target_parent_id' => $financeMainFolder->id])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');

        // 6. ALLOWED to move own HR subfolder into another subfolder inside HR department (200)
        $this->patchJson("/api/v1/archive/folders/{$hrSubAId}/move", ['target_parent_id' => $hrSubBId])
            ->assertOk()
            ->assertJsonPath('data.parent_id', $hrSubBId)
            ->assertJsonPath('data.department_id', $hrDeptId)
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/قسم-الموارد-البشرية/أرشيف-الإجازات/ملفات-التوظيف-2026');

        // 7. ALLOWED to move own HR subfolder into another General Folder or directly to Root Folder (department_id becomes null!)
        $this->patchJson("/api/v1/archive/folders/{$hrSubAId}/move", ['target_parent_id' => $generalFolderId])
            ->assertOk()
            ->assertJsonPath('data.parent_id', $generalFolderId)
            ->assertJsonPath('data.department_id', null)
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/الأرشيف-العام-المحدث/ملفات-التوظيف-2026');

        $this->patchJson("/api/v1/archive/folders/{$hrSubAId}/move", ['target_parent_id' => null])
            ->assertOk()
            ->assertJsonPath('data.parent_id', $rootFolder->id)
            ->assertJsonPath('data.department_id', null)
            ->assertJsonPath('data.s3_path', 'wadi-alain-archive/ملفات-التوظيف-2026');

        // 8. Once moved to Root (department_id = null), it is a General Folder -> any user with archive.update-folders can still rename/move it!
        $this->patchJson("/api/v1/archive/folders/{$hrSubAId}", ['name' => 'تعديل عام للمجلد'])
            ->assertOk()
            ->assertJsonPath('data.name', 'تعديل عام للمجلد');

        Sanctum::actingAs($superAdmin, ['*']);
        $this->patchJson("/api/v1/archive/folders/{$hrSubAId}", ['name' => 'لائحة عامة للمؤسسة'])
            ->assertOk()
            ->assertJsonPath('data.name', 'لائحة عامة للمؤسسة');
    }

    public function test_view_create_and_upload_are_scoped_to_own_active_department_and_general_folders(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $superAdmin = $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        $hrDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم الموارد البشرية'])->assertCreated()->json('data.id');
        $financeDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم المالية'])->assertCreated()->json('data.id');

        $hrMain = Folder::query()->where('department_id', $hrDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();
        $financeMain = Folder::query()->where('department_id', $financeDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        $generalId = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'الأرشيف العام'])->assertCreated()->json('data.id');
        $hrSubId = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'ملفات التوظيف', 'parent_id' => $hrMain->id])->assertCreated()->json('data.id');
        $financeSubId = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'سندات الصرف', 'parent_id' => $financeMain->id])->assertCreated()->json('data.id');

        $upload = fn (int $folderId, string $name): int => (int) $this->presignAndConfirmFile($folderId, $name)['id'];

        $generalFileId = $upload($generalId, 'general.pdf');
        $hrFileId = $upload($hrSubId, 'hr.pdf');
        $financeFileId = $upload($financeSubId, 'finance.pdf');

        // HR employee with all archive permissions (NOT super admin)
        $employee = User::withoutEvents(fn () => User::factory()->create([
            'user_name' => '770001122',
            'password' => 'StrongPass99',
            'is_active' => true,
            'must_change_password' => false,
        ]));
        $employee->departments()->attach($hrDeptId, ['is_active' => true]);
        $employee->givePermissionTo([
            SystemPermission::ARCHIVE_VIEW->value,
            SystemPermission::ARCHIVE_CREATE_FOLDERS->value,
            SystemPermission::ARCHIVE_UPDATE_FOLDERS->value,
            SystemPermission::ARCHIVE_UPLOAD_FILES->value,
        ]);

        Sanctum::actingAs($employee, ['*']);

        // ---- A. Active HR member: sees ALL folders in the directory list,
        //         can ENTER General + HR only, blocked from entering Finance ----
        $listedIds = collect($this->getJson('/api/v1/archive/folders')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($generalId, $listedIds);
        $this->assertContains($hrMain->id, $listedIds);
        $this->assertContains($financeMain->id, $listedIds);

        $searchIds = collect($this->getJson('/api/v1/archive/folders?search=سندات')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($financeSubId, $searchIds);

        $rootChildren = collect($this->getJson("/api/v1/archive/folders/{$rootFolder->id}")->assertOk()->json('data.children'))->pluck('id')->all();
        $this->assertContains($financeMain->id, $rootChildren);
        $this->assertContains($hrMain->id, $rootChildren);

        $this->getJson("/api/v1/archive/folders/{$hrMain->id}")->assertOk();
        $this->getJson("/api/v1/archive/folders/{$generalId}")->assertOk();
        $this->getJson("/api/v1/archive/folders/{$financeMain->id}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');
        $this->getJson("/api/v1/archive/folders?parent_id={$financeMain->id}")->assertForbidden();

        // Files listing / details stay scoped to General + HR only
        $fileIds = collect($this->getJson('/api/v1/archive/files')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$generalFileId, $hrFileId], $fileIds);
        $this->getJson("/api/v1/archive/files/{$hrFileId}")->assertOk();
        $this->getJson("/api/v1/archive/files/{$financeFileId}")->assertForbidden();
        $this->getJson("/api/v1/archive/files?folder_id={$financeSubId}")->assertForbidden();

        // Create folders
        $this->postJson('/api/v1/archive/folders', ['name' => 'محاولة', 'parent_id' => $financeMain->id])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');
        $this->postJson('/api/v1/archive/folders', ['name' => 'محاولة', 'department_id' => $financeDeptId])->assertForbidden();
        $this->postJson('/api/v1/archive/folders', ['name' => 'مقابلات 2026', 'parent_id' => $hrMain->id])
            ->assertCreated()
            ->assertJsonPath('data.department_id', $hrDeptId);
        $this->postJson('/api/v1/archive/folders', ['name' => 'نماذج عامة'])
            ->assertCreated()
            ->assertJsonPath('data.department_id', null);

        // Upload files (presign & confirm blocked outside own active department)
        $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $financeSubId,
            'original_name' => 'x.pdf',
            'mime_type' => 'application/pdf',
        ])->assertForbidden();
        $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $financeSubId,
            'storage_key' => 'wadi-alain-archive/قسم-المالية/سندات-الصرف/x.pdf',
            'original_name' => 'x.pdf',
        ])->assertForbidden();
        $upload($hrSubId, 'hr-2.pdf');

        // ---- B. Deactivated in departments_users -> CAN STILL LOGIN & enter/manage General Folders ONLY ----
        $employee->departments()->updateExistingPivot($hrDeptId, ['is_active' => false]);
        $this->postJson('/api/v1/auth/login', [
            'user_name' => '770001122',
            'password' => 'StrongPass99',
        ])->assertOk();
        Sanctum::actingAs($employee->fresh(), ['*']);
        $this->assertGeneralOnlyAccess($rootFolder, $hrMain, $hrSubId, $hrFileId, $generalId, $upload);

        // ---- C. Department itself deactivated with users -> CAN STILL LOGIN & enter/manage General Folders ONLY ----
        $employee->departments()->updateExistingPivot($hrDeptId, ['is_active' => true]);
        Department::query()->whereKey($hrDeptId)->update(['is_active' => false]);
        $employee->departments()->updateExistingPivot($hrDeptId, ['is_active' => false]);
        $this->postJson('/api/v1/auth/login', [
            'user_name' => '770001122',
            'password' => 'StrongPass99',
        ])->assertOk();
        Sanctum::actingAs($employee->fresh(), ['*']);
        $this->assertGeneralOnlyAccess($rootFolder, $hrMain, $hrSubId, $hrFileId, $generalId, $upload);

        // ---- D. User without any department -> sees all folder list, enters & manages General Folders ONLY ----
        $employee->departments()->detach();
        Sanctum::actingAs($employee->fresh(), ['*']);
        $this->assertGeneralOnlyAccess($rootFolder, $hrMain, $hrSubId, $hrFileId, $generalId, $upload);

        // ---- E. Deactivated at system level (users.is_active = false) -> blocked completely from login & system ----
        User::query()->whereKey($employee->id)->update(['is_active' => false]);
        $this->postJson('/api/v1/auth/login', [
            'user_name' => '770001122',
            'password' => 'StrongPass99',
        ])->assertForbidden()
            ->assertJsonPath('message', 'الحساب موقف، يرجى التواصل مع الإدارة.');

        Sanctum::actingAs($employee->fresh(), ['*']);
        $this->getJson('/api/v1/archive/folders')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ACCOUNT_DEACTIVATED');

        // Super Admin still sees & enters everything
        Sanctum::actingAs($superAdmin, ['*']);
        $this->getJson("/api/v1/archive/folders/{$financeMain->id}")->assertOk();
        $this->getJson("/api/v1/archive/files/{$hrFileId}")->assertOk();
    }

    private function assertGeneralOnlyAccess(Folder $rootFolder, Folder $hrMain, int $hrSubId, int $hrFileId, int $generalId, \Closure $upload): void
    {
        // Can see ALL folders in directory list, including HR folder & general folders
        $listedIds = collect($this->getJson('/api/v1/archive/folders')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($generalId, $listedIds);
        $this->assertContains($hrMain->id, $listedIds);

        // Cannot ENTER HR folder, cannot open HR files, cannot create or upload or update inside HR
        $this->getJson("/api/v1/archive/folders/{$hrMain->id}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');
        $this->getJson("/api/v1/archive/folders?parent_id={$hrMain->id}")->assertForbidden();
        $this->getJson("/api/v1/archive/files/{$hrFileId}")->assertForbidden();
        $this->getJson("/api/v1/archive/files?folder_id={$hrSubId}")->assertForbidden();

        $files = collect($this->getJson('/api/v1/archive/files')->assertOk()->json('data'));
        $this->assertNotContains($hrFileId, $files->pluck('id')->all());

        $this->postJson('/api/v1/archive/folders', ['name' => 'محاولة بعد الإيقاف', 'parent_id' => $hrMain->id])->assertForbidden();
        $this->patchJson("/api/v1/archive/folders/{$hrSubId}", ['name' => 'تعديل مرفوض'])->assertForbidden();
        $this->patchJson("/api/v1/archive/folders/{$hrSubId}/move", ['target_parent_id' => null])->assertForbidden();
        $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $hrSubId,
            'original_name' => 'blocked.pdf',
            'mime_type' => 'application/pdf',
        ])->assertForbidden();
        $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $hrSubId,
            'storage_key' => 'wadi-alain-archive/قسم-الموارد-البشرية/ملفات-التوظيف/blocked.pdf',
            'original_name' => 'blocked.pdf',
        ])->assertForbidden();

        // Can ENTER, CREATE, RENAME, MOVE, and UPLOAD on General Folders freely
        $this->getJson("/api/v1/archive/folders/{$generalId}")->assertOk();
        $createdGeneralSubId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'عام '.uniqid(),
            'parent_id' => $generalId,
        ])->assertCreated()
            ->assertJsonPath('data.department_id', null)
            ->json('data.id');

        $this->patchJson("/api/v1/archive/folders/{$createdGeneralSubId}", [
            'name' => 'عام محدث '.uniqid(),
        ])->assertOk();

        // Move general subfolder to Root and back under generalId (while blocked from moving into HR)
        $this->patchJson("/api/v1/archive/folders/{$createdGeneralSubId}/move", [
            'target_parent_id' => $hrMain->id,
        ])->assertForbidden();
        $this->patchJson("/api/v1/archive/folders/{$createdGeneralSubId}/move", [
            'target_parent_id' => $rootFolder->id,
        ])->assertOk();

        $upload($generalId, 'general-'.uniqid().'.pdf');
    }

    public function test_updating_department_name_automatically_renames_its_archive_folder_and_relocates_s3_files(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        // 1. Create department -> auto-creates its archive folder
        $deptId = (int) $this->postJson('/api/v1/departments', [
            'name' => 'قسم العلاقات العامة',
            'description' => 'العلاقات الخارجية',
        ])->assertCreated()->json('data.id');

        $deptFolder = Folder::query()
            ->where('department_id', $deptId)
            ->where('parent_id', $rootFolder->id)
            ->firstOrFail();

        // 2. Create a subfolder inside the department folder and upload a file
        $subId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'بيانات صحفية',
            'parent_id' => $deptFolder->id,
        ])->assertCreated()->json('data.id');

        $uploaded = $this->presignAndConfirmFile($subId, 'press-2026.pdf');

        $fileId = (int) $uploaded['id'];
        $oldStorageKey = (string) $uploaded['storage_key'];
        $this->assertStringStartsWith('wadi-alain-archive/قسم-العلاقات-العامة/بيانات-صحفية/', $oldStorageKey);
        Storage::disk('s3')->assertExists($oldStorageKey);

        // 3. Rename the Department -> automatically renames its Archive folder and relocates nested S3 files!
        $this->patchJson("/api/v1/departments/{$deptId}", [
            'name' => 'قسم الاتصال المؤسسي',
        ])->assertOk()
            ->assertJsonPath('data.name', 'قسم الاتصال المؤسسي');

        $this->assertSame('قسم الاتصال المؤسسي', $deptFolder->fresh()->name);

        $relocatedFile = File::findOrFail($fileId);
        $this->assertStringStartsWith('wadi-alain-archive/قسم-الاتصال-المؤسسي/بيانات-صحفية/', $relocatedFile->storage_key);
        Storage::disk('s3')->assertExists($relocatedFile->storage_key);
        Storage::disk('s3')->assertMissing($oldStorageKey);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'archive',
            'event' => 'updated',
            'subject_id' => $deptFolder->id,
            'description' => 'تم تحديث اسم مجلد الأرشيف تلقائياً من (قسم العلاقات العامة) إلى (قسم الاتصال المؤسسي) تبعاً لتحديث اسم القسم.',
        ]);
    }

    public function test_image_presign_issues_private_webp_thumbnail_and_relocates_it_when_folder_is_renamed(): void
    {
        Storage::fake('s3');
        Storage::fake('local');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $folderId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'معرض الصور',
        ])->assertCreated()->json('data.id');

        $presignRes = $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $folderId,
            'files' => [
                ['original_name' => 'event-cover.jpg', 'mime_type' => 'image/jpeg', 'size' => 102400],
                ['original_name' => 'report.pdf', 'mime_type' => 'application/pdf', 'size' => 20480],
            ],
        ])->assertOk();

        $imageKey = (string) $presignRes->json('data.files.0.storage_key');
        $thumbKey = (string) $presignRes->json('data.files.0.thumbnail.storage_key');
        $pdfThumb = $presignRes->json('data.files.1.thumbnail');

        $this->assertStringContainsString('/thumbnails/', $thumbKey);
        $this->assertStringEndsWith('.webp', $thumbKey);
        $this->assertSame('image/webp', $presignRes->json('data.files.0.thumbnail.headers.Content-Type'));
        $this->assertNull($pdfThumb);

        Storage::disk('s3')->put($imageKey, str_repeat('J', 400));
        Storage::disk('s3')->put($thumbKey, str_repeat('W', 120));

        $confirmRes = $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $folderId,
            'files' => [
                [
                    'storage_key' => $imageKey,
                    'thumbnail_key' => $thumbKey,
                    'original_name' => 'event-cover.jpg',
                    'mime_type' => 'image/jpeg',
                    'size' => 400,
                ],
            ],
        ])->assertCreated();

        $fileId = (int) $confirmRes->json('data.files.0.id');
        $this->assertSame($thumbKey, $confirmRes->json('data.files.0.thumbnail_key'));

        // Renaming the folder relocates BOTH original image and WebP thumbnail on S3
        $this->patchJson("/api/v1/archive/folders/{$folderId}", [
            'name' => 'صور الفعاليات',
        ])->assertOk();

        $relocated = File::findOrFail($fileId);
        $this->assertStringStartsWith('wadi-alain-archive/صور-الفعاليات/', $relocated->storage_key);
        $this->assertStringStartsWith('wadi-alain-archive/صور-الفعاليات/thumbnails/', (string) $relocated->thumbnail_key);
        Storage::disk('s3')->assertExists($relocated->storage_key);
        Storage::disk('s3')->assertExists((string) $relocated->thumbnail_key);
        Storage::disk('s3')->assertMissing($thumbKey);
    }

    public function test_update_and_move_single_and_multiple_files_syncs_s3_and_enforces_permissions_and_department_scope(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $superAdmin = $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        $hrDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم الموارد البشرية'])->assertCreated()->json('data.id');
        $financeDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم المالية'])->assertCreated()->json('data.id');

        $hrMain = Folder::query()->where('department_id', $hrDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();
        $financeMain = Folder::query()->where('department_id', $financeDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        $hrSubId = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'ملفات الموظفين', 'parent_id' => $hrMain->id])->assertCreated()->json('data.id');
        $generalId = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'الأرشيف العام'])->assertCreated()->json('data.id');

        // Upload 2 PDFs and 1 image with companion WebP thumbnail inside HR
        $pdfOne = $this->presignAndConfirmFile($hrMain->id, 'contract-a.pdf');
        $pdfTwo = $this->presignAndConfirmFile($hrMain->id, 'contract-b.pdf');
        $financePdf = $this->presignAndConfirmFile($financeMain->id, 'finance-ledger.pdf');

        $presignImg = $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $hrMain->id,
            'original_name' => 'employee-photo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 400,
        ])->assertOk();
        $imgKey = (string) $presignImg->json('data.files.0.storage_key');
        $imgThumbKey = (string) $presignImg->json('data.files.0.thumbnail.storage_key');
        Storage::disk('s3')->put($imgKey, str_repeat('I', 400));
        Storage::disk('s3')->put($imgThumbKey, str_repeat('T', 120));

        $confirmedImg = $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $hrMain->id,
            'storage_key' => $imgKey,
            'thumbnail_key' => $imgThumbKey,
            'original_name' => 'employee-photo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 400,
        ])->assertCreated()->json('data.files.0');

        $pdfOneId = (int) $pdfOne['id'];
        $pdfTwoId = (int) $pdfTwo['id'];
        $imgId = (int) $confirmedImg['id'];
        $financePdfId = (int) $financePdf['id'];

        // 1. Update file name preserves extension automatically & prevents extension tampering / duplicates
        $this->patchJson("/api/v1/archive/files/{$pdfOneId}", ['original_name' => 'contract-a.docx'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code', 'INVALID_FILE_EXTENSION');

        $this->patchJson("/api/v1/archive/files/{$pdfOneId}", ['original_name' => 'contract-b'])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'DUPLICATE_FILE_NAME');

        $this->patchJson("/api/v1/archive/files/{$pdfOneId}", ['original_name' => 'عقد الموظف الأول'])
            ->assertOk()
            ->assertJsonPath('message', 'تم تحديث الملف بنجاح.')
            ->assertJsonPath('data.original_name', 'عقد الموظف الأول.pdf');

        // 2. Single file move (via unified files/move endpoint) updates image + companion thumbnail on DB & S3 immediately
        $moveImgRes = $this->patchJson('/api/v1/archive/files/move', [
            'file_id' => $imgId,
            'target_folder_id' => $hrSubId,
        ])->assertOk()
            ->assertJsonPath('message', 'تم نقل الملف بنجاح.')
            ->assertJsonPath('data.moved_count', 1)
            ->assertJsonPath('data.files.0.folder_id', $hrSubId);

        $newImgKey = (string) $moveImgRes->json('data.files.0.storage_key');
        $newThumbKey = (string) $moveImgRes->json('data.files.0.thumbnail_key');
        $this->assertStringStartsWith('wadi-alain-archive/قسم-الموارد-البشرية/ملفات-الموظفين/', $newImgKey);
        $this->assertStringStartsWith('wadi-alain-archive/قسم-الموارد-البشرية/ملفات-الموظفين/thumbnails/', $newThumbKey);
        Storage::disk('s3')->assertExists($newImgKey);
        Storage::disk('s3')->assertExists($newThumbKey);
        Storage::disk('s3')->assertMissing($imgKey);
        Storage::disk('s3')->assertMissing($imgThumbKey);

        // 3. Employee without archive.update-files permission gets 403 FORBIDDEN even when holding archive.update-folders
        $foldersOnlyUser = User::withoutEvents(fn () => User::factory()->create(['is_active' => true, 'must_change_password' => false]));
        $foldersOnlyUser->departments()->attach($hrDeptId, ['is_active' => true]);
        $foldersOnlyUser->givePermissionTo([
            SystemPermission::ARCHIVE_VIEW->value,
            SystemPermission::ARCHIVE_UPDATE_FOLDERS->value,
        ]);

        Sanctum::actingAs($foldersOnlyUser, ['*']);
        $this->patchJson("/api/v1/archive/files/{$pdfOneId}", ['original_name' => 'تعديل بدون صلاحية'])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'FORBIDDEN');
        $this->patchJson('/api/v1/archive/files/move', ['file_ids' => [$pdfOneId, $pdfTwoId], 'target_folder_id' => $hrSubId])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'FORBIDDEN');

        // 4. HR Employee WITH archive.update-files permission
        $hrFileEditor = User::withoutEvents(fn () => User::factory()->create(['is_active' => true, 'must_change_password' => false]));
        $hrFileEditor->departments()->attach($hrDeptId, ['is_active' => true]);
        $hrFileEditor->givePermissionTo([
            SystemPermission::ARCHIVE_VIEW->value,
            SystemPermission::ARCHIVE_UPDATE_FILES->value,
        ]);

        Sanctum::actingAs($hrFileEditor, ['*']);

        // Blocked from updating/moving another department's file or moving HR file into Finance
        $this->patchJson("/api/v1/archive/files/{$financePdfId}", ['original_name' => 'تعديل غير مصرح'])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');
        $this->patchJson('/api/v1/archive/files/move', ['file_ids' => [$pdfOneId], 'target_folder_id' => $financeMain->id])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');
        $this->patchJson('/api/v1/archive/files/move', ['file_ids' => [$pdfOneId, $pdfTwoId], 'target_folder_id' => $financeMain->id])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');

        // ALLOWED to bulk-move multiple HR files to Root Folder (target_folder_id: null) -> becomes general files!
        $bulkRootRes = $this->patchJson('/api/v1/archive/files/move', [
            'file_ids' => [$pdfOneId, $pdfTwoId],
            'target_folder_id' => null,
        ])->assertOk()
            ->assertJsonPath('data.moved_count', 2)
            ->assertJsonPath('data.files.0.folder_id', $rootFolder->id)
            ->assertJsonPath('data.files.1.folder_id', $rootFolder->id);

        $rootPdfOneKey = (string) $bulkRootRes->json('data.files.0.storage_key');
        $this->assertStringStartsWith('wadi-alain-archive/', $rootPdfOneKey);
        $this->assertStringNotContainsString('قسم-الموارد-البشرية', $rootPdfOneKey);
        Storage::disk('s3')->assertExists($rootPdfOneKey);
        Storage::disk('s3')->assertMissing((string) $pdfOne['storage_key']);

        // ALLOWED to rename and move General Folder files as non-super-admin
        $this->patchJson('/api/v1/archive/files/move', [
            'file_ids' => [$pdfOneId, $pdfTwoId],
            'target_folder_id' => $generalId,
        ])->assertOk()
            ->assertJsonPath('data.moved_count', 2)
            ->assertJsonPath('data.files.0.folder_id', $generalId);

        $this->putJson("/api/v1/archive/files/{$pdfTwoId}", ['original_name' => 'نموذج عام معتمد'])
            ->assertOk()
            ->assertJsonPath('data.original_name', 'نموذج عام معتمد.pdf');

        // 5. Super Admin CAN move General / HR files into ANY department (including Finance)
        Sanctum::actingAs($superAdmin, ['*']);
        $this->putJson('/api/v1/archive/files/move', [
            'file_ids' => [$pdfOneId],
            'target_folder_id' => $financeMain->id,
        ])->assertOk()
            ->assertJsonPath('data.moved_count', 1)
            ->assertJsonPath('data.files.0.folder_id', $financeMain->id);

        $movedToFinance = File::findOrFail($pdfOneId);
        $this->assertStringStartsWith('wadi-alain-archive/قسم-المالية/', $movedToFinance->storage_key);
        Storage::disk('s3')->assertExists($movedToFinance->storage_key);

        // Moving back to a folder that already has the same filename is blocked with 409 DUPLICATE_FILE_NAME
        $this->presignAndConfirmFile($generalId, 'نموذج عام معتمد.pdf');
        $this->patchJson("/api/v1/archive/files/{$pdfOneId}", ['original_name' => 'contract-x.pdf'])->assertOk();
        $this->presignAndConfirmFile($generalId, 'contract-x.pdf');
        $this->patchJson('/api/v1/archive/files/move', [
            'file_ids' => [$pdfOneId],
            'target_folder_id' => $generalId,
        ])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'DUPLICATE_FILE_NAME');
    }

    public function test_s3_http_timeouts_ipv4_config_and_batch_object_inspection(): void
    {
        $s3HttpConfig = config('filesystems.disks.s3.http');
        $this->assertIsArray($s3HttpConfig);
        $this->assertEquals(5.0, $s3HttpConfig['connect_timeout'] ?? null);
        $this->assertEquals(20.0, $s3HttpConfig['timeout'] ?? null);
        $this->assertSame(2, config('filesystems.disks.s3.retries'));

        if (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            $this->assertSame(CURL_IPRESOLVE_V4, $s3HttpConfig['curl'][CURLOPT_IPRESOLVE] ?? null);
        }

        Storage::fake('s3');
        config(['filesystems.archive_disk' => 's3']);

        Storage::disk('s3')->put('wadi-alain-archive/doc.pdf', str_repeat('a', 4096));
        Storage::disk('s3')->put('wadi-alain-archive/thumbnails/photo.webp', str_repeat('b', 1024));

        $storage = app(ArchiveCloudStorageInterface::class);

        $inspected = $storage->inspectCloudObjects([
            'wadi-alain-archive/doc.pdf',
            'wadi-alain-archive/thumbnails/photo.webp',
            'wadi-alain-archive/missing.pdf',
            'wadi-alain-archive/doc.pdf',
        ]);

        $this->assertCount(3, $inspected);
        $this->assertTrue($inspected['wadi-alain-archive/doc.pdf']['exists']);
        $this->assertSame(4096, $inspected['wadi-alain-archive/doc.pdf']['size']);
        $this->assertTrue($inspected['wadi-alain-archive/thumbnails/photo.webp']['exists']);
        $this->assertSame(1024, $inspected['wadi-alain-archive/thumbnails/photo.webp']['size']);
        $this->assertFalse($inspected['wadi-alain-archive/missing.pdf']['exists']);
        $this->assertSame(0, $inspected['wadi-alain-archive/missing.pdf']['size']);
        $this->assertNull($inspected['wadi-alain-archive/missing.pdf']['mime_type']);
    }

    public function test_folders_and_files_search_return_full_paths_and_breadcrumbs_with_department_scoping(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $superAdmin = $this->actingAsSuperAdmin();

        $hrDept = Department::factory()->active()->create(['name' => 'الموارد البشرية']);
        $financeDept = Department::factory()->active()->create(['name' => 'الشؤون المالية']);

        $rootFolder = Folder::query()->create([
            'name' => 'wadi-alain-archive',
            'parent_id' => null,
            'department_id' => null,
            'created_by' => $superAdmin->id,
        ]);

        $hrMain = Folder::query()->create([
            'name' => 'الموارد البشرية',
            'parent_id' => $rootFolder->id,
            'department_id' => $hrDept->id,
            'created_by' => $superAdmin->id,
        ]);
        $hrContracts2026 = Folder::query()->create([
            'name' => 'عقود 2026',
            'parent_id' => $hrMain->id,
            'department_id' => $hrDept->id,
            'created_by' => $superAdmin->id,
        ]);

        $financeMain = Folder::query()->create([
            'name' => 'الشؤون المالية',
            'parent_id' => $rootFolder->id,
            'department_id' => $financeDept->id,
            'created_by' => $superAdmin->id,
        ]);
        $financeContracts2026 = Folder::query()->create([
            'name' => 'عقود 2026',
            'parent_id' => $financeMain->id,
            'department_id' => $financeDept->id,
            'created_by' => $superAdmin->id,
        ]);

        $generalTemplates = Folder::query()->create([
            'name' => 'نماذج العقود',
            'parent_id' => $rootFolder->id,
            'department_id' => null,
            'created_by' => $superAdmin->id,
        ]);

        $trashedFolder = Folder::query()->create([
            'name' => 'عقود محذوفة',
            'parent_id' => $generalTemplates->id,
            'department_id' => null,
            'created_by' => $superAdmin->id,
        ]);
        $trashedFolder->delete();

        $hrContractFile = $this->presignAndConfirmFile($hrContracts2026->id, 'عقد توظيف.pdf');
        $financeContractFile = $this->presignAndConfirmFile($financeContracts2026->id, 'عقد توريد مالي.pdf');
        $generalGuideFile = $this->presignAndConfirmFile($generalTemplates->id, 'دليل العقود.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $trashedFile = File::query()->create([
            'original_name' => 'عقد محذوف.pdf',
            'storage_key' => 'wadi-alain-archive/نماذج-العقود/عقد-محذوف.pdf',
            'bucket' => 'test-bucket',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'status' => File::STATUS_UPLOADED,
            'size' => 128,
            'folder_id' => $generalTemplates->id,
            'uploaded_by' => $superAdmin->id,
        ]);
        $trashedFile->delete();

        // 1. Folder search finds matching nested folders across levels with distinct full paths & breadcrumbs
        $foldersSearchRes = $this->getJson('/api/v1/archive/folders?search=2026')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $pathsById = collect($foldersSearchRes->json('data'))->pluck('path', 'id')->all();
        $this->assertSame('wadi-alain-archive/الموارد البشرية/عقود 2026', $pathsById[$hrContracts2026->id] ?? null);
        $this->assertSame('wadi-alain-archive/الشؤون المالية/عقود 2026', $pathsById[$financeContracts2026->id] ?? null);
        $this->assertCount(3, $foldersSearchRes->json('data.0.breadcrumbs'));

        // Soft-deleted folder is excluded from folder search
        $trashedSearchIds = collect($this->getJson('/api/v1/archive/folders?search=محذوفة')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertNotContains($trashedFolder->id, $trashedSearchIds);

        // 2. Super Admin file search finds matching files across all departments with full path & breadcrumbs
        $adminFilesRes = $this->getJson('/api/v1/archive/files?search=عقد')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $adminFiles = collect($adminFilesRes->json('data'));
        $financeItem = $adminFiles->firstWhere('id', (int) $financeContractFile['id']);
        $this->assertNotNull($financeItem);
        $this->assertSame('wadi-alain-archive/الشؤون المالية/عقود 2026/عقد توريد مالي.pdf', $financeItem['path']);
        $this->assertSame('wadi-alain-archive/الشؤون المالية/عقود 2026', $financeItem['folder_path']);
        $this->assertCount(3, $financeItem['breadcrumbs']);

        // 3. Regular HR employee: files search is scoped to General + HR only; folder directory keeps existing visibility with paths
        $hrEmployee = User::withoutEvents(
            fn () => User::factory()->active()->forDepartment($hrDept)->create(['must_change_password' => false])
        );
        $hrEmployee->givePermissionTo(SystemPermission::ARCHIVE_VIEW->value);
        Sanctum::actingAs($hrEmployee, ['*']);

        $hrFilesRes = $this->getJson('/api/v1/archive/files?search=عقد')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (int) $hrContractFile['id'])
            ->assertJsonPath('data.0.path', 'wadi-alain-archive/الموارد البشرية/عقود 2026/عقد توظيف.pdf')
            ->assertJsonPath('data.0.folder_path', 'wadi-alain-archive/الموارد البشرية/عقود 2026')
            ->assertJsonCount(3, 'data.0.breadcrumbs');

        $hrGeneralFileRes = $this->getJson('/api/v1/archive/files?search=دليل')
            ->assertOk()
            ->assertJsonPath('data.0.id', (int) $generalGuideFile['id'])
            ->assertJsonPath('data.0.path', 'wadi-alain-archive/نماذج العقود/دليل العقود.docx')
            ->assertJsonCount(2, 'data.0.breadcrumbs');

        $this->assertNotContains((int) $financeContractFile['id'], collect($hrFilesRes->json('data'))->pluck('id')->all());
        $this->assertNotContains($trashedFile->id, collect($hrGeneralFileRes->json('data'))->pluck('id')->all());

        // Single file details also include path, folder_path, and breadcrumbs
        $this->getJson('/api/v1/archive/files/'.(int) $hrContractFile['id'])
            ->assertOk()
            ->assertJsonPath('data.path', 'wadi-alain-archive/الموارد البشرية/عقود 2026/عقد توظيف.pdf')
            ->assertJsonPath('data.folder_path', 'wadi-alain-archive/الموارد البشرية/عقود 2026')
            ->assertJsonCount(3, 'data.breadcrumbs');
    }
}
