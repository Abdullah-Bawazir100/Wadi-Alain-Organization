<?php

namespace Tests\Feature\RecycleBin;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Database\Seeders\ArchiveRootFolderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class RecycleBinApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_soft_delete_list_preview_restore_and_force_delete_full_folder_tree_and_files(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        $hrDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم الموارد البشرية'])->assertCreated()->json('data.id');
        $hrMain = Folder::query()->where('department_id', $hrDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        // Create parent subfolder + nested child subfolder + empty folder
        $contractsId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'عقود 2026',
            'parent_id' => $hrMain->id,
        ])->assertCreated()->json('data.id');

        $appendicesId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'ملاحق العقود',
            'parent_id' => $contractsId,
        ])->assertCreated()->json('data.id');

        $emptyFolderId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'مجلد فارغ',
            'parent_id' => $hrMain->id,
        ])->assertCreated()->json('data.id');

        // Upload PDFs and Image with WebP thumbnail across tree
        $contractPdf = $this->uploadMockedFile($contractsId, 'contract.pdf', 'application/pdf');
        $appendixImage = $this->uploadMockedFile($appendicesId, 'scan.jpg', 'image/jpeg', withThumbnail: true);
        $earlierTrashedPdf = $this->uploadMockedFile($contractsId, 'old-draft.pdf', 'application/pdf');

        // 1. Protect Root folder and Department Main folder from soft-delete
        $this->deleteJson('/api/v1/archive/folders', ['folder_id' => $rootFolder->id])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'PROTECTED_ARCHIVE_FOLDER');

        $this->deleteJson('/api/v1/archive/folders', ['folder_id' => $hrMain->id])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'PROTECTED_ARCHIVE_FOLDER');

        // 2. Soft delete a single file explicitly first (remains independent root trashed item)
        $this->deleteJson('/api/v1/archive/files', ['file_id' => $earlierTrashedPdf->id])
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 1);

        // 3. Deleting an EMPTY folder succeeds immediately WITHOUT confirmation
        $this->deleteJson('/api/v1/archive/folders', [
            'folder_id' => $emptyFolderId,
        ])->assertOk()
            ->assertJsonPath('data.deleted_folders_count', 1)
            ->assertJsonPath('data.deleted_subfolders_count', 0)
            ->assertJsonPath('data.deleted_files_count', 0);

        // 3b. Deleting a POPULATED folder tree without `confirm` returns 409 asking for confirmation
        $this->deleteJson('/api/v1/archive/folders', [
            'folder_id' => $contractsId,
        ])->assertStatus(409)
            ->assertJsonPath('errors.code', 'FOLDER_HAS_CONTENTS')
            ->assertJsonPath('errors.requires_confirmation', true)
            ->assertJsonPath('errors.folders_count', 1)
            ->assertJsonPath('errors.subfolders_count', 1)
            ->assertJsonPath('errors.files_count', 2);

        $this->assertNotSoftDeleted('folders', ['id' => $contractsId]);

        // 3c. Confirming deletion (`confirm: true`) moves the populated tree to Recycle Bin without touching S3
        $this->deleteJson('/api/v1/archive/folders', [
            'folder_ids' => [$contractsId],
            'confirm' => true,
        ])->assertOk()
            ->assertJsonPath('data.deleted_folders_count', 1)
            ->assertJsonPath('data.deleted_subfolders_count', 1)
            ->assertJsonPath('data.deleted_files_count', 2);

        // Verify active Archive no longer shows deleted items, but S3 storage is STILL completely intact
        $this->getJson("/api/v1/archive/folders/{$contractsId}")->assertNotFound();
        Storage::disk('s3')->assertExists($contractPdf->storage_key);
        Storage::disk('s3')->assertExists($appendixImage->storage_key);
        Storage::disk('s3')->assertExists((string) $appendixImage->thumbnail_key);
        Storage::disk('s3')->assertExists($earlierTrashedPdf->storage_key);

        // 4. Inspect Recycle Bin root: shows contractsId, emptyFolderId, earlierTrashedPdf (NOT child folder/files with deleted_with_parent=true)
        $binList = $this->getJson('/api/v1/recycle-bin')->assertOk();
        $this->assertSame(3, $binList->json('meta.total'));

        $this->getJson('/api/v1/recycle-bin?type=folders')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/recycle-bin?type=files')->assertOk()->assertJsonPath('meta.total', 1);

        // 5. Inspect trashed populated folder details including nested cascade children, files, and original breadcrumbs
        $details = $this->getJson("/api/v1/recycle-bin/folders/{$contractsId}")->assertOk();
        $details->assertJsonPath('data.item_type', 'folder')
            ->assertJsonPath('data.trashed_children_count', 1)
            ->assertJsonPath('data.trashed_files_count', 1)
            ->assertJsonPath('data.children.0.id', $appendicesId)
            ->assertJsonPath('data.children.0.files.0.id', $appendixImage->id)
            ->assertJsonPath('data.breadcrumbs.2.name', 'عقود 2026');

        // 6. Restore contractsId WITH contents (`include_contents=true`):
        //    - restores contractsId, appendicesId, contractPdf, appendixImage
        //    - preserves earlierTrashedPdf in Recycle Bin!
        $this->postJson('/api/v1/recycle-bin/folders/restore', [
            'folder_id' => $contractsId,
            'include_contents' => true,
        ])->assertOk()
            ->assertJsonPath('data.restored_count', 1);

        $this->getJson("/api/v1/archive/folders/{$contractsId}")
            ->assertOk()
            ->assertJsonPath('data.children.0.id', $appendicesId)
            ->assertJsonPath('data.files.0.id', $contractPdf->id);

        $this->getJson("/api/v1/archive/files/{$appendixImage->id}")->assertOk();
        $this->assertSoftDeleted('files', ['id' => $earlierTrashedPdf->id]);

        // 7. Restore standalone file back to contractsId
        $this->postJson('/api/v1/recycle-bin/files/restore', [
            'file_ids' => [$earlierTrashedPdf->id],
        ])->assertOk()
            ->assertJsonPath('data.restored_count', 1);

        $this->getJson("/api/v1/archive/files/{$earlierTrashedPdf->id}")
            ->assertOk()
            ->assertJsonPath('data.folder_id', $contractsId);

        // 8. Soft-delete again, then PERMANENTLY DELETE from Recycle Bin and confirm S3 objects are freed!
        $this->deleteJson('/api/v1/archive/folders', ['folder_id' => $contractsId, 'confirm' => true])->assertOk();

        $this->deleteJson('/api/v1/recycle-bin/folders', ['folder_id' => $contractsId])
            ->assertOk()
            ->assertJsonPath('data.deleted_folders_count', 1)
            ->assertJsonPath('data.deleted_subfolders_count', 1)
            ->assertJsonPath('data.deleted_files_count', 3);

        $this->assertDatabaseMissing('folders', ['id' => $contractsId]);
        $this->assertDatabaseMissing('folders', ['id' => $appendicesId]);
        $this->assertDatabaseMissing('files', ['id' => $contractPdf->id]);
        $this->assertDatabaseMissing('files', ['id' => $appendixImage->id]);
        $this->assertDatabaseMissing('files', ['id' => $earlierTrashedPdf->id]);

        Storage::disk('s3')->assertMissing($contractPdf->storage_key);
        Storage::disk('s3')->assertMissing($appendixImage->storage_key);
        Storage::disk('s3')->assertMissing((string) $appendixImage->thumbnail_key);
        Storage::disk('s3')->assertMissing($earlierTrashedPdf->storage_key);

        // Verify activity logs recorded deleted, restored, and force_deleted events
        $events = Activity::query()->pluck('event')->all();
        $this->assertContains('deleted', $events);
        $this->assertContains('restored', $events);
        $this->assertContains('force_deleted', $events);
    }

    public function test_auto_restores_trashed_ancestors_supports_partial_restore_and_resolves_name_conflicts_safely(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        $generalParentId = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مستندات عامة'])->assertCreated()->json('data.id');
        $childFolderId = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مجلد فرعي', 'parent_id' => $generalParentId])->assertCreated()->json('data.id');

        $fileOne = $this->uploadMockedFile($childFolderId, 'policy.pdf', 'application/pdf');
        $fileTwo = $this->uploadMockedFile($generalParentId, 'overview.pdf', 'application/pdf');

        // Delete entire parent folder tree (`generalParentId`)
        $this->deleteJson('/api/v1/archive/folders', ['folder_id' => $generalParentId, 'confirm' => true])->assertOk();

        // A) Restore ONLY child file (`fileOne`) directly while its parent (`childFolderId`) & grandparent (`generalParentId`) are still trashed
        $this->postJson('/api/v1/recycle-bin/files/restore', [
            'file_id' => $fileOne->id,
        ])->assertOk();

        // Both ancestors auto-restored, while unrelated `fileTwo` remains safely in Recycle Bin and promoted to top-level trashed!
        $this->assertNotSoftDeleted('folders', ['id' => $generalParentId]);
        $this->assertNotSoftDeleted('folders', ['id' => $childFolderId]);
        $this->assertNotSoftDeleted('files', ['id' => $fileOne->id]);
        $this->assertSoftDeleted('files', ['id' => $fileTwo->id]);
        $this->assertFalse((bool) File::withTrashed()->findOrFail($fileTwo->id)->deleted_with_parent);

        // B) Delete `fileOne` & `generalParentId` subtree again, create conflicting active folder & file, test `fail` vs `rename`
        $this->deleteJson('/api/v1/archive/files', ['file_id' => $fileOne->id])->assertOk();
        $this->deleteJson('/api/v1/archive/folders', ['folder_id' => $generalParentId, 'confirm' => true])->assertOk();

        // Re-create a brand new active folder with the SAME name under root!
        $newActiveGeneralId = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مستندات عامة'])->assertCreated()->json('data.id');
        $newActiveFile = $this->uploadMockedFile($newActiveGeneralId, 'active-file.pdf', 'application/pdf');

        // Restoring with default `fail` returns 409 conflict
        $this->postJson('/api/v1/recycle-bin/folders/restore', [
            'folder_id' => $generalParentId,
            'include_contents' => false,
        ])->assertStatus(409)
            ->assertJsonPath('errors.code', 'DUPLICATE_FOLDER_NAME');

        // Restoring with `on_conflict=rename` + `include_contents=false`:
        // - auto-renames folder to `مستندات عامة (مستعاد)`
        // - preserves `newActiveFile` S3 object inside `مستندات عامة`
        // - promotes `childFolderId` and `fileTwo` to top-level trashed items in Recycle Bin
        $restoreRes = $this->postJson('/api/v1/recycle-bin/folders/restore', [
            'folder_id' => $generalParentId,
            'include_contents' => false,
            'on_conflict' => 'rename',
        ])->assertOk();

        $this->assertSame('مستندات عامة (مستعاد)', $restoreRes->json('data.folders.0.name'));
        Storage::disk('s3')->assertExists($newActiveFile->storage_key);
        $this->assertSoftDeleted('folders', ['id' => $childFolderId]);
        $this->assertFalse((bool) Folder::withTrashed()->findOrFail($childFolderId)->deleted_with_parent);
    }

    public function test_active_parent_rename_relocates_trashed_file_on_s3_and_allows_clean_restore(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $parentId = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'المشاريع'])->assertCreated()->json('data.id');
        $trashedImg = $this->uploadMockedFile($parentId, 'plan.png', 'image/png', withThumbnail: true);
        $oldStorageKey = $trashedImg->storage_key;
        $oldThumbKey = (string) $trashedImg->thumbnail_key;

        // Soft-delete `plan.png`
        $this->deleteJson('/api/v1/archive/files', ['file_id' => $trashedImg->id])->assertOk();

        // Rename active parent folder from `المشاريع` -> `المشاريع المعتمدة`
        $this->patchJson("/api/v1/archive/folders/{$parentId}", ['name' => 'المشاريع المعتمدة'])->assertOk();

        $updatedTrashed = File::withTrashed()->findOrFail($trashedImg->id);
        $this->assertStringStartsWith('wadi-alain-archive/المشاريع-المعتمدة/', $updatedTrashed->storage_key);
        Storage::disk('s3')->assertExists($updatedTrashed->storage_key);
        Storage::disk('s3')->assertExists((string) $updatedTrashed->thumbnail_key);
        Storage::disk('s3')->assertMissing($oldStorageKey);
        Storage::disk('s3')->assertMissing($oldThumbKey);

        // Restore `plan.png` cleanly with S3 object present at new key
        $this->postJson('/api/v1/recycle-bin/files/restore', [
            'file_id' => $trashedImg->id,
        ])->assertOk();

        // Conflict on file name restore (`on_conflict=rename` preserves extension!)
        $duplicate = $this->uploadMockedFile($parentId, 'dup.pdf', 'application/pdf');
        $this->deleteJson('/api/v1/archive/files', ['file_id' => $duplicate->id])->assertOk();
        $this->uploadMockedFile($parentId, 'dup.pdf', 'application/pdf');

        $this->postJson('/api/v1/recycle-bin/files/restore', [
            'file_id' => $duplicate->id,
            'on_conflict' => 'rename',
        ])->assertOk()
            ->assertJsonPath('data.files.0.original_name', 'dup (مستعاد).pdf');
    }

    public function test_department_scoping_on_recycle_bin_view_restore_force_delete_and_empty(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        $hrDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم HR'])->assertCreated()->json('data.id');
        $itDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم IT'])->assertCreated()->json('data.id');

        $hrMain = Folder::query()->where('department_id', $hrDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();
        $itMain = Folder::query()->where('department_id', $itDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        $hrSub = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'ملفات HR', 'parent_id' => $hrMain->id])->assertCreated()->json('data.id');
        $itSub = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'ملفات IT', 'parent_id' => $itMain->id])->assertCreated()->json('data.id');
        $generalSub = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'ملف عام'])->assertCreated()->json('data.id');

        $hrFile = $this->uploadMockedFile($hrSub, 'hr.pdf', 'application/pdf');
        $itFile = $this->uploadMockedFile($itSub, 'it.pdf', 'application/pdf');
        $generalFile = $this->uploadMockedFile($generalSub, 'gen.pdf', 'application/pdf');

        $this->deleteJson('/api/v1/archive/folders', ['folder_ids' => [$hrSub, $itSub, $generalSub], 'confirm' => true])->assertOk();

        // Create HR-scoped user with Recycle Bin permissions
        $hrUser = User::factory()->active()->forDepartment(Department::findOrFail($hrDeptId))->create([
            'must_change_password' => false,
        ]);
        $hrUser->givePermissionTo([
            SystemPermission::RECYCLE_BIN_VIEW->value,
            SystemPermission::RECYCLE_BIN_RESTORE->value,
            SystemPermission::RECYCLE_BIN_FORCE_DELETE->value,
        ]);
        Sanctum::actingAs($hrUser, ['*']);

        // HR user sees ONLY HR + General trashed folders (2 items, NOT IT's folder)
        $this->getJson('/api/v1/recycle-bin')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // HR user is denied access to IT trashed folder details, restore, and force-delete
        $this->getJson("/api/v1/recycle-bin/folders/{$itSub}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');

        $this->postJson('/api/v1/recycle-bin/folders/restore', ['folder_id' => $itSub])
            ->assertForbidden();

        $this->deleteJson('/api/v1/recycle-bin/folders', ['folder_id' => $itSub])
            ->assertForbidden();

        // Empty Recycle Bin as HR user purges ONLY HR + General items and leaves IT folder & S3 intact!
        $this->deleteJson('/api/v1/recycle-bin/empty')
            ->assertOk()
            ->assertJsonPath('data.deleted_folders_count', 2)
            ->assertJsonPath('data.deleted_files_count', 2);

        $this->assertDatabaseMissing('folders', ['id' => $hrSub]);
        $this->assertDatabaseMissing('folders', ['id' => $generalSub]);
        Storage::disk('s3')->assertMissing($hrFile->storage_key);
        Storage::disk('s3')->assertMissing($generalFile->storage_key);

        $this->assertSoftDeleted('folders', ['id' => $itSub]);
        $this->assertSoftDeleted('files', ['id' => $itFile->id]);
        Storage::disk('s3')->assertExists($itFile->storage_key);
    }

    public function test_recycle_bin_stats_returns_counts_and_reclaimable_size_scoped_by_department(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();

        // Empty Recycle Bin initially
        $this->getJson('/api/v1/recycle-bin/stats')
            ->assertOk()
            ->assertJsonPath('data.deleted_folders_count', 0)
            ->assertJsonPath('data.deleted_files_count', 0)
            ->assertJsonPath('data.total_deleted_count', 0)
            ->assertJsonPath('data.reclaimable_size_bytes', 0)
            ->assertJsonPath('data.reclaimable_size_human', '0 B')
            ->assertJsonPath('data.file_types.pdf.count', 0)
            ->assertJsonPath('data.file_types.word.count', 0)
            ->assertJsonPath('data.file_types.excel.count', 0)
            ->assertJsonPath('data.file_types.images_and_others.count', 0)
            ->assertJsonCount(1, 'data.by_department')
            ->assertJsonPath('data.by_department.0.is_general', true)
            ->assertJsonPath('data.by_department.0.total_deleted_count', 0);

        $hrDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم الموارد'])->assertCreated()->json('data.id');
        $itDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم التقنية'])->assertCreated()->json('data.id');
        $financeDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم المالية'])->assertCreated()->json('data.id');

        $hrMain = Folder::query()->where('department_id', $hrDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();
        $itMain = Folder::query()->where('department_id', $itDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        $hrParent = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'أب الموارد', 'parent_id' => $hrMain->id])->assertCreated()->json('data.id');
        $hrChild = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'فرعي الموارد', 'parent_id' => $hrParent])->assertCreated()->json('data.id');
        $itFolder = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مجلد التقنية', 'parent_id' => $itMain->id])->assertCreated()->json('data.id');
        $generalFolder = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مجلد عام'])->assertCreated()->json('data.id');

        // Keep an active file inside HR main (must NOT be counted in Recycle Bin stats)
        $this->uploadMockedFile($hrMain->id, 'active-hr.pdf', 'application/pdf', sizeBytes: 1024);

        // Files across PDF, Word, Excel, and Images & Others to be soft-deleted
        $this->uploadMockedFile($hrParent, 'hr-1.pdf', 'application/pdf', sizeBytes: 512);
        $this->uploadMockedFile($hrChild, 'hr-letter.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', sizeBytes: 1536);
        $this->uploadMockedFile($itFolder, 'it-budget.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', sizeBytes: 2048);
        $this->uploadMockedFile($itFolder, 'it-report.csv', 'text/csv', sizeBytes: 1024);
        $this->uploadMockedFile($itFolder, 'it-diagram.png', 'image/png', sizeBytes: 1024);
        $generalFile = $this->uploadMockedFile($generalFolder, 'gen-archive.zip', 'application/zip', sizeBytes: 2048);

        $this->deleteJson('/api/v1/archive/folders', [
            'folder_ids' => [$hrParent, $itFolder],
            'confirm' => true,
        ])->assertOk();

        $this->deleteJson('/api/v1/archive/files', ['file_id' => $generalFile->id])->assertOk();

        // Super Admin sees all 3 deleted folders + 6 deleted files (8192 bytes = 8 KB), file types breakdown, and all 3 departments (incl. Finance 0) + General
        $adminStats = $this->getJson('/api/v1/recycle-bin/stats')
            ->assertOk()
            ->assertJsonPath('data.deleted_folders_count', 3)
            ->assertJsonPath('data.deleted_files_count', 6)
            ->assertJsonPath('data.total_deleted_count', 9)
            ->assertJsonPath('data.reclaimable_size_bytes', 8192)
            ->assertJsonPath('data.reclaimable_size_human', '8 KB')
            ->assertJsonPath('data.file_types.pdf.count', 1)
            ->assertJsonPath('data.file_types.pdf.size_bytes', 512)
            ->assertJsonPath('data.file_types.word.count', 1)
            ->assertJsonPath('data.file_types.word.size_bytes', 1536)
            ->assertJsonPath('data.file_types.excel.count', 2)
            ->assertJsonPath('data.file_types.excel.size_bytes', 3072)
            ->assertJsonPath('data.file_types.images_and_others.count', 2)
            ->assertJsonPath('data.file_types.images_and_others.size_bytes', 3072)
            ->assertJsonCount(4, 'data.by_department');

        $byDept = collect($adminStats->json('data.by_department'));
        $this->assertSame(4, $byDept->firstWhere('department_id', $hrDeptId)['total_deleted_count']);
        $this->assertSame(4, $byDept->firstWhere('department_id', $itDeptId)['total_deleted_count']);
        $this->assertSame(0, $byDept->firstWhere('department_id', $financeDeptId)['total_deleted_count']);
        $this->assertSame(1, $byDept->firstWhere('is_general', true)['total_deleted_count']);

        // Super Admin filtered by HR department sees ONLY HR deleted subtree (2 folders, 2 files: 1 PDF + 1 Word, 2048 bytes)
        $this->getJson("/api/v1/recycle-bin/stats?department_id={$hrDeptId}")
            ->assertOk()
            ->assertJsonPath('data.deleted_folders_count', 2)
            ->assertJsonPath('data.deleted_files_count', 2)
            ->assertJsonPath('data.total_deleted_count', 4)
            ->assertJsonPath('data.reclaimable_size_bytes', 2048)
            ->assertJsonPath('data.reclaimable_size_human', '2 KB')
            ->assertJsonPath('data.file_types.pdf.count', 1)
            ->assertJsonPath('data.file_types.word.count', 1)
            ->assertJsonPath('data.file_types.excel.count', 0)
            ->assertJsonPath('data.file_types.images_and_others.count', 0)
            ->assertJsonCount(1, 'data.by_department')
            ->assertJsonPath('data.by_department.0.department_id', $hrDeptId);

        // HR user sees ONLY HR + General items (2 folders, 3 files, total 5, 4096 bytes = 4 KB)
        $hrUser = User::factory()->active()->forDepartment(Department::findOrFail($hrDeptId))->create([
            'must_change_password' => false,
        ]);
        $hrUser->givePermissionTo([
            SystemPermission::RECYCLE_BIN_VIEW->value,
            SystemPermission::RECYCLE_BIN_FORCE_DELETE->value,
        ]);
        Sanctum::actingAs($hrUser, ['*']);

        $this->getJson('/api/v1/recycle-bin/stats')
            ->assertOk()
            ->assertJsonPath('data.deleted_folders_count', 2)
            ->assertJsonPath('data.deleted_files_count', 3)
            ->assertJsonPath('data.total_deleted_count', 5)
            ->assertJsonPath('data.reclaimable_size_bytes', 4096)
            ->assertJsonPath('data.reclaimable_size_human', '4 KB')
            ->assertJsonPath('data.file_types.pdf.count', 1)
            ->assertJsonPath('data.file_types.word.count', 1)
            ->assertJsonPath('data.file_types.excel.count', 0)
            ->assertJsonPath('data.file_types.images_and_others.count', 1)
            ->assertJsonCount(2, 'data.by_department')
            ->assertJsonPath('data.by_department.0.department_id', $hrDeptId)
            ->assertJsonPath('data.by_department.1.is_general', true);

        // HR user passing IT department filter receives 0 items and empty department list (no leakage)
        $this->getJson("/api/v1/recycle-bin/stats?department_id={$itDeptId}")
            ->assertOk()
            ->assertJsonPath('data.total_deleted_count', 0)
            ->assertJsonCount(0, 'data.by_department');

        // Emptying Recycle Bin as HR user clears HR + General stats to zero while preserving IT items
        $this->deleteJson('/api/v1/recycle-bin/empty')->assertOk();

        $this->getJson('/api/v1/recycle-bin/stats')
            ->assertOk()
            ->assertJsonPath('data.deleted_folders_count', 0)
            ->assertJsonPath('data.deleted_files_count', 0)
            ->assertJsonPath('data.total_deleted_count', 0)
            ->assertJsonPath('data.reclaimable_size_bytes', 0)
            ->assertJsonPath('data.reclaimable_size_human', '0 B');

        $this->actingAsSuperAdmin();
        $this->getJson('/api/v1/recycle-bin/stats')
            ->assertOk()
            ->assertJsonPath('data.deleted_folders_count', 1)
            ->assertJsonPath('data.deleted_files_count', 3)
            ->assertJsonPath('data.total_deleted_count', 4)
            ->assertJsonPath('data.reclaimable_size_bytes', 4096)
            ->assertJsonPath('data.reclaimable_size_human', '4 KB')
            ->assertJsonPath('data.file_types.excel.count', 2)
            ->assertJsonPath('data.file_types.images_and_others.count', 1);
    }

    private function uploadMockedFile(
        int $folderId,
        string $originalName,
        string $mimeType,
        bool $withThumbnail = false,
        int $sizeBytes = 512,
    ): File {
        $presignRes = $this->postJson('/api/v1/archive/files/presign', [
            'folder_id' => $folderId,
            'files' => [
                [
                    'original_name' => $originalName,
                    'mime_type' => $mimeType,
                    'size' => $sizeBytes,
                ],
            ],
        ])->assertOk();

        $storageKey = (string) $presignRes->json('data.files.0.storage_key');
        Storage::disk('s3')->put($storageKey, str_repeat('X', $sizeBytes));

        $payloadItem = [
            'storage_key' => $storageKey,
            'original_name' => $originalName,
            'mime_type' => $mimeType,
            'size' => $sizeBytes,
        ];

        if ($withThumbnail) {
            $thumbKey = (string) $presignRes->json('data.files.0.thumbnail.storage_key');
            Storage::disk('s3')->put($thumbKey, str_repeat('T', 120));
            $payloadItem['thumbnail_key'] = $thumbKey;
        }

        $confirmRes = $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $folderId,
            'files' => [$payloadItem],
        ])->assertCreated();

        return File::findOrFail((int) $confirmRes->json('data.files.0.id'));
    }
}
