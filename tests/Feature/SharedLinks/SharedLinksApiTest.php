<?php

namespace Tests\Feature\SharedLinks;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\SharedLink;
use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Database\Seeders\ArchiveRootFolderSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SharedLinksApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_share_management_endpoints_flexible_duration_and_removed_public_api_routes(): void
    {
        Storage::fake('s3');
        config([
            'filesystems.archive_root_folder' => 'wadi-alain-archive',
            'sharing.frontend_url' => 'https://archive.institution.test',
        ]);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();
        $hrDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم الموارد البشرية'])->assertCreated()->json('data.id');
        $hrMain = Folder::query()->where('department_id', $hrDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        $contractsId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'عقود 2026',
            'parent_id' => $hrMain->id,
        ])->assertCreated()->json('data.id');

        $subFolderId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'ملاحق فرعية',
            'parent_id' => $contractsId,
        ])->assertCreated()->json('data.id');

        $emptyFolderId = (int) $this->postJson('/api/v1/archive/folders', [
            'name' => 'مجلد فارغ',
            'parent_id' => $hrMain->id,
        ])->assertCreated()->json('data.id');

        $fileOne = $this->uploadMockedFile($contractsId, 'alpha-contract.pdf', 'application/pdf', 2048);
        $fileTwo = $this->uploadMockedFile($contractsId, 'beta-photo.png', 'image/png', 4096);
        $subFile = $this->uploadMockedFile($subFolderId, 'appendix.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 1024);

        // 1. Create single file share with custom arbitrary duration (e.g. 10 hours)
        $fileShareRes = $this->postJson('/api/v1/shares', [
            'resource_type' => 'file',
            'resource_id' => $fileOne->id,
            'duration_hours' => 10,
            'title' => 'مشاركة عقد التوظيف',
        ])->assertCreated()
            ->assertJsonPath('data.resource_type', 'file')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.allow_view', true)
            ->assertJsonPath('data.allow_download', true);

        $fileShareUuid = (string) $fileShareRes->json('data.id');
        $fileShareUrl = (string) $fileShareRes->json('data.share_url');
        $this->assertStringStartsWith('https://archive.institution.test/share/', $fileShareUrl);
        $fileToken = basename($fileShareUrl);

        // Plain token must NEVER be stored in DB — only SHA-256 token_hash
        $storedFileShare = SharedLink::query()->where('uuid', $fileShareUuid)->firstOrFail();
        $this->assertSame(hash('sha256', $fileToken), $storedFileShare->token_hash);
        $this->assertSame(10, (int) round(now()->diffInHours($storedFileShare->expires_at)));

        // 2. Create nested folder share (e.g. 360 hours = 15 days) & empty folder share (default duration)
        $folderShareRes = $this->postJson('/api/v1/shares', [
            'resource_type' => 'folder',
            'resource_id' => $contractsId,
            'duration_hours' => 360,
            'title' => 'بوابة عقود 2026',
        ])->assertCreated()
            ->assertJsonPath('data.resource_type', 'folder');
        $folderShareUuid = (string) $folderShareRes->json('data.id');
        $folderToken = basename((string) $folderShareRes->json('data.share_url'));

        $emptyShareRes = $this->postJson('/api/v1/shares', [
            'resource_type' => 'folder',
            'resource_id' => $emptyFolderId,
        ])->assertCreated();
        $emptyToken = basename((string) $emptyShareRes->json('data.share_url'));

        // 3. Index lists all 3 shares cleanly; removed endpoints (`GET /shares/{uuid}` and `/public/shares/*`) are unavailable
        $this->getJson('/api/v1/shares')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->getJson("/api/v1/shares/{$folderShareUuid}")->assertStatus(405);
        $this->getJson("/api/v1/public/shares/{$folderToken}")->assertNotFound();

        // 4. Update link via PUT/PATCH (title, arbitrary duration 720h, allow_download toggle)
        $this->putJson("/api/v1/shares/{$fileShareUuid}", [
            'title' => 'عقد التوظيف - محدث',
            'duration_hours' => 720,
            'allow_download' => false,
            'allow_view' => true,
        ])->assertOk()
            ->assertJsonPath('data.title', 'عقد التوظيف - محدث')
            ->assertJsonPath('data.allow_view', true)
            ->assertJsonPath('data.allow_download', false);

        // Cannot disable both view and download simultaneously
        $this->patchJson("/api/v1/shares/{$fileShareUuid}", [
            'allow_view' => false,
            'allow_download' => false,
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'SHARE_VIEW_DISABLED');

        // Re-enable download for subsequent portal checks
        $this->patchJson("/api/v1/shares/{$fileShareUuid}", [
            'allow_download' => true,
        ])->assertOk()
            ->assertJsonPath('data.allow_download', true);

        // 5. Public Laravel Blade preview portal renders with institutional identity, scoped breadcrumbs, pagination, view & download
        auth()->forgetGuards();

        $this->withoutToken()->get("/share/{$emptyToken}")
            ->assertOk()
            ->assertSee('مجلد فارغ');

        $this->withoutToken()->get("/share/{$folderToken}?per_page=1")
            ->assertOk()
            ->assertSee('مؤسسة وادي العين للتنمية الاجتماعية')
            ->assertSee('/images/organization-logo.jpg')
            ->assertSee('--brand-primary: #050C6B')
            ->assertSee('--brand-secondary: #C89B3C')
            ->assertSee('عقود 2026')
            ->assertSee('ملاحق فرعية')
            ->assertDontSee('قسم الموارد البشرية')
            ->assertDontSee('wadi-alain-archive')
            ->assertSee('alpha-contract.pdf')
            ->assertDontSee('beta-photo.png');

        // Browse subfolder inside shared folder
        $this->withoutToken()->get("/share/{$folderToken}/folders/{$subFolderId}")
            ->assertOk()
            ->assertSee('ملاحق فرعية')
            ->assertSee('appendix.docx')
            ->assertSee("/share/{$folderToken}/files/{$subFile->id}/view")
            ->assertSee("/share/{$folderToken}/files/{$subFile->id}/download");

        // View & download redirects to short-lived S3 Pre-Signed URL & updates download count
        $this->withoutToken()->get("/share/{$folderToken}/files/{$fileTwo->id}/view")->assertRedirect();
        $this->withoutToken()->get("/share/{$folderToken}/files/{$fileTwo->id}/download")->assertRedirect();

        $this->assertSame(1, SharedLink::query()->where('uuid', $folderShareUuid)->value('download_count'));

        // Single-file portal view + download
        $this->withoutToken()->get("/share/{$fileToken}")
            ->assertOk()
            ->assertSee('alpha-contract.pdf')
            ->assertSee("/share/{$fileToken}/files/{$fileOne->id}/view")
            ->assertSee("/share/{$fileToken}/files/{$fileOne->id}/download");

        $this->withoutToken()->get("/share/{$fileToken}/files/{$fileOne->id}/view")->assertRedirect();
        $this->withoutToken()->get("/share/{$fileToken}/files/{$fileOne->id}/download")->assertRedirect();

        $this->assertTrue(Activity::query()->where('event', 'shared_link_created')->exists());
        $this->assertTrue(Activity::query()->where('log_name', 'shared_links')->where('event', 'updated')->exists());
        $this->assertTrue(Activity::query()->where('event', 'shared_link_accessed')->exists());
        $this->assertTrue(Activity::query()->where('event', 'shared_link_downloaded')->exists());
    }

    public function test_expiration_permanent_revocation_view_download_flags_idor_move_and_soft_delete_protection(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();
        $hrDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم الموارد'])->assertCreated()->json('data.id');
        $financeDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم المالية'])->assertCreated()->json('data.id');

        $hrMain = Folder::query()->where('department_id', $hrDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();
        $financeMain = Folder::query()->where('department_id', $financeDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        $hrShareFolder = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مجلد مشارك', 'parent_id' => $hrMain->id])->assertCreated()->json('data.id');
        $hrSubFolder = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مجلد فرعي', 'parent_id' => $hrShareFolder])->assertCreated()->json('data.id');
        $hrOutsideFolder = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'خارج المشاركة', 'parent_id' => $hrMain->id])->assertCreated()->json('data.id');

        $movableFile = $this->uploadMockedFile($hrSubFolder, 'policy.pdf', 'application/pdf');
        $financeFile = $this->uploadMockedFile($financeMain->id, 'secret-ledger.pdf', 'application/pdf');

        // A) Share folder with allow_download = false (duration 24h)
        $viewOnlyShare = $this->postJson('/api/v1/shares', [
            'resource_type' => 'folder',
            'resource_id' => $hrShareFolder,
            'duration_hours' => 24,
            'allow_view' => true,
            'allow_download' => false,
        ])->assertCreated();
        $viewOnlyUuid = (string) $viewOnlyShare->json('data.id');
        $viewOnlyToken = basename((string) $viewOnlyShare->json('data.share_url'));

        auth()->forgetGuards();

        // View permitted -> 302; download disabled -> 403
        $this->withoutToken()->get("/share/{$viewOnlyToken}/files/{$movableFile->id}/view")->assertRedirect();
        $this->withoutToken()->get("/share/{$viewOnlyToken}/files/{$movableFile->id}/download")
            ->assertForbidden()
            ->assertSee('تم تعطيل تنزيل الملفات على رابط المشاركة هذا.');

        // IDOR attempts on folder & file outside shared tree -> 403 + audit log
        $this->withoutToken()->get("/share/{$viewOnlyToken}/folders/{$financeMain->id}")->assertForbidden();
        $this->withoutToken()->get("/share/{$viewOnlyToken}/files/{$financeFile->id}/download")->assertForbidden();
        $this->assertTrue(Activity::query()->where('event', 'shared_link_unauthorized_attempt')->exists());

        // Toggle allow_view = false, allow_download = true via PATCH -> view blocked (403), download allowed (302)
        $this->actingAsSuperAdmin();
        $this->patchJson("/api/v1/shares/{$viewOnlyUuid}", [
            'allow_view' => false,
            'allow_download' => true,
        ])->assertOk();

        auth()->forgetGuards();
        $this->withoutToken()->get("/share/{$viewOnlyToken}/files/{$movableFile->id}/view")->assertForbidden();
        $this->withoutToken()->get("/share/{$viewOnlyToken}/files/{$movableFile->id}/download")->assertRedirect();

        // B) Moving `movableFile` outside shared folder immediately blocks access
        $this->actingAsSuperAdmin();
        $this->patchJson('/api/v1/archive/files/move', [
            'file_id' => $movableFile->id,
            'target_folder_id' => $hrOutsideFolder,
        ])->assertOk();

        auth()->forgetGuards();
        $this->withoutToken()->get("/share/{$viewOnlyToken}/files/{$movableFile->id}/download")->assertForbidden();

        // C) Expiration blocks access with 410 & records event
        $this->travel(25)->hours();

        $this->withoutToken()->get("/share/{$viewOnlyToken}")
            ->assertStatus(410)
            ->assertSee('انتهت صلاحية');
        $this->assertTrue(Activity::query()->where('event', 'shared_link_expired_attempt')->exists());

        // D) Permanent revocation disables link immediately (410) and blocks further updates
        $this->travelBack();
        $this->actingAsSuperAdmin();
        $this->deleteJson("/api/v1/shares/{$viewOnlyUuid}")
            ->assertOk()
            ->assertJsonPath('data.status', 'revoked');

        $this->patchJson("/api/v1/shares/{$viewOnlyUuid}", ['duration_hours' => 72])
            ->assertStatus(410)
            ->assertJsonPath('errors.code', 'SHARED_LINK_REVOKED');

        auth()->forgetGuards();
        $this->withoutToken()->get("/share/{$viewOnlyToken}")
            ->assertStatus(410)
            ->assertSee('تم إلغاء رابط المشاركة');

        // E) Soft-deleting shared resource automatically revokes active shares targeting it
        $this->actingAsSuperAdmin();
        $folderToDeleteShare = $this->postJson('/api/v1/shares', [
            'resource_type' => 'folder',
            'resource_id' => $hrShareFolder,
            'duration_hours' => 48,
        ])->assertCreated();
        $deletedFolderToken = basename((string) $folderToDeleteShare->json('data.share_url'));

        $this->deleteJson('/api/v1/archive/folders', [
            'folder_id' => $hrShareFolder,
            'confirm' => true,
        ])->assertOk();

        auth()->forgetGuards();
        $this->withoutToken()->get("/share/{$deletedFolderToken}")
            ->assertStatus(410)
            ->assertSee('تم إلغاء رابط المشاركة');
    }

    public function test_password_protected_share_flow_rate_limiting_and_session_unlock(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $generalId = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مجلد عام'])->assertCreated()->json('data.id');
        $file = $this->uploadMockedFile($generalId, 'secret-doc.pdf', 'application/pdf');

        $shareRes = $this->postJson('/api/v1/shares', [
            'resource_type' => 'folder',
            'resource_id' => $generalId,
            'password' => 'Wadi2026#',
        ])->assertCreated()
            ->assertJsonPath('data.password_protected', true);

        $shareUuid = (string) $shareRes->json('data.id');
        $token = basename((string) $shareRes->json('data.share_url'));

        // Password must NOT be stored plaintext
        $dbRecord = SharedLink::query()->where('uuid', $shareUuid)->firstOrFail();
        $this->assertNotSame('Wadi2026#', $dbRecord->password_hash);

        auth()->forgetGuards();

        // 1. Before password verification: password prompt shown, no files leaked, direct folder/download blocked with 423
        $this->withoutToken()->get("/share/{$token}")
            ->assertOk()
            ->assertSee('هذا الرابط محمي بكلمة مرور')
            ->assertDontSee('secret-doc.pdf');

        $this->withoutToken()->get("/share/{$token}/folders/{$generalId}")->assertStatus(423);
        $this->withoutToken()->get("/share/{$token}/files/{$file->id}/download")->assertStatus(423);

        // 2. Correct password unlocks session & grants access
        $this->withoutToken()->post("/share/{$token}/verify-password", [
            'password' => 'Wadi2026#',
        ])->assertRedirect("/share/{$token}");

        $this->withoutToken()->get("/share/{$token}")
            ->assertOk()
            ->assertSee('secret-doc.pdf');

        $this->withoutToken()->get("/share/{$token}/files/{$file->id}/download")->assertRedirect();

        // 3. Updating password invalidates existing session unlock automatically
        $this->actingAsSuperAdmin();
        $this->patchJson("/api/v1/shares/{$shareUuid}", ['password' => 'NewPass99#'])->assertOk();

        auth()->forgetGuards();
        $this->withoutToken()->get("/share/{$token}")
            ->assertOk()
            ->assertSee('هذا الرابط محمي بكلمة مرور')
            ->assertDontSee('secret-doc.pdf');

        // 4. Rate limiting blocks repeated wrong password attempts with 429 (limit = 5/min; 1 valid attempt consumed above)
        for ($i = 1; $i <= 4; $i++) {
            $this->withoutToken()->from("/share/{$token}")->post("/share/{$token}/verify-password", [
                'password' => 'WrongGuess',
            ])->assertRedirect("/share/{$token}")->assertSessionHasErrors('password');
        }

        $this->withoutToken()->post("/share/{$token}/verify-password", [
            'password' => 'WrongGuess',
        ])->assertStatus(429);
    }

    public function test_unified_permission_department_scoping_settings_and_spatie_integrity(): void
    {
        Storage::fake('s3');
        config(['filesystems.archive_root_folder' => 'wadi-alain-archive']);

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAsSuperAdmin();
        $this->seed(ArchiveRootFolderSeeder::class);

        $shareRole = Role::query()->create([
            'name' => 'hr_share_role',
            'label' => 'مشارك الموارد',
            'is_system' => false,
            'is_template' => false,
            'guard_name' => SystemPermission::GUARD,
        ]);
        $shareRole->givePermissionTo([
            SystemPermission::ARCHIVE_VIEW->value,
            SystemPermission::SHARED_LINKS_MANAGE->value,
        ]);

        $viewOnlyArchiveRole = Role::query()->create([
            'name' => 'archive_reader_only',
            'label' => 'مستعرض أرشيف فقط',
            'is_system' => false,
            'is_template' => false,
            'guard_name' => SystemPermission::GUARD,
        ]);
        $viewOnlyArchiveRole->givePermissionTo([
            SystemPermission::ARCHIVE_VIEW->value,
        ]);

        $rootFolder = Folder::query()->whereNull('parent_id')->where('name', 'wadi-alain-archive')->firstOrFail();
        $hrDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم HR'])->assertCreated()->json('data.id');
        $itDeptId = (int) $this->postJson('/api/v1/departments', ['name' => 'قسم IT'])->assertCreated()->json('data.id');

        $hrMain = Folder::query()->where('department_id', $hrDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();
        $itMain = Folder::query()->where('department_id', $itDeptId)->where('parent_id', $rootFolder->id)->firstOrFail();

        $hrSub = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مجلد HR', 'parent_id' => $hrMain->id])->assertCreated()->json('data.id');
        $itSub = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مجلد IT', 'parent_id' => $itMain->id])->assertCreated()->json('data.id');
        $generalSub = (int) $this->postJson('/api/v1/archive/folders', ['name' => 'مجلد عام'])->assertCreated()->json('data.id');

        // Customize system settings without needing share_default_duration_hours inside share_allowed_durations_hours
        $this->patchJson('/api/v1/settings', [
            'share_default_duration_hours' => 120,
            'share_download_url_ttl_minutes' => 5,
            'organization_name' => 'أرشيف وادي العين',
            'share_portal_title' => 'بوابة المشاركة المؤسسية',
        ])->assertOk()
            ->assertJsonPath('data.share_default_duration_hours', 120)
            ->assertJsonPath('data.share_download_url_ttl_minutes', 5);

        // Super Admin creates a share inside IT (outside HR user's department)
        $itShareUuid = (string) $this->postJson('/api/v1/shares', [
            'resource_type' => 'folder',
            'resource_id' => $itSub,
        ])->assertCreated()->json('data.id');

        // User without shared-links.manage is denied (403) on all share endpoints
        $reader = User::factory()->active()->forDepartment(Department::findOrFail($hrDeptId))->create([
            'must_change_password' => false,
        ]);
        $reader->assignRole($viewOnlyArchiveRole);
        Sanctum::actingAs($reader->fresh(), ['*']);

        $this->getJson('/api/v1/shares')->assertForbidden();
        $this->postJson('/api/v1/shares', ['resource_type' => 'folder', 'resource_id' => $hrSub])->assertForbidden();
        $this->patchJson("/api/v1/shares/{$itShareUuid}", ['title' => 'x'])->assertForbidden();
        $this->deleteJson("/api/v1/shares/{$itShareUuid}")->assertForbidden();

        // HR user with unified permission `shared-links.manage`
        $hrUser = User::factory()->active()->forDepartment(Department::findOrFail($hrDeptId))->create([
            'must_change_password' => false,
        ]);
        $hrUser->assignRole($shareRole);
        Sanctum::actingAs($hrUser->fresh(), ['*']);

        // Cannot share Root folder or IT department folder
        $this->postJson('/api/v1/shares', [
            'resource_type' => 'folder',
            'resource_id' => $rootFolder->id,
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'PROTECTED_ARCHIVE_ROOT_SHARE');

        $this->postJson('/api/v1/shares', [
            'resource_type' => 'folder',
            'resource_id' => $itSub,
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'ARCHIVE_DEPARTMENT_FORBIDDEN');

        // Can share HR subfolder & General folder freely (arbitrary duration OR defaults to 120h from settings)
        $hrShareRes = $this->postJson('/api/v1/shares', [
            'resource_type' => 'folder',
            'resource_id' => $hrSub,
        ])->assertCreated();
        $hrShareUuid = (string) $hrShareRes->json('data.id');
        $hrToken = basename((string) $hrShareRes->json('data.share_url'));

        $this->postJson('/api/v1/shares', [
            'resource_type' => 'folder',
            'resource_id' => $generalSub,
            'duration_hours' => 75,
        ])->assertCreated();

        // Verify default duration 120h was applied
        $hrShareDb = SharedLink::query()->where('uuid', $hrShareUuid)->firstOrFail();
        $this->assertSame(120, (int) round(now()->diffInHours($hrShareDb->expires_at)));

        // Verify updated org branding on Blade portal
        auth()->forgetGuards();
        $this->withoutToken()->get("/share/{$hrToken}")
            ->assertOk()
            ->assertSee('أرشيف وادي العين')
            ->assertSee('بوابة المشاركة المؤسسية');

        // HR user index shows HR + General shares (2), NOT IT department share
        Sanctum::actingAs($hrUser->fresh(), ['*']);
        $this->getJson('/api/v1/shares')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Cannot update or revoke IT share (outside department)
        $this->patchJson("/api/v1/shares/{$itShareUuid}", ['duration_hours' => 10])->assertForbidden();
        $this->deleteJson("/api/v1/shares/{$itShareUuid}")->assertForbidden();

        // Can update and permanently revoke own department share
        $this->patchJson("/api/v1/shares/{$hrShareUuid}", ['duration_hours' => 15, 'title' => 'رابط محدث'])->assertOk();
        $this->deleteJson("/api/v1/shares/{$hrShareUuid}")->assertOk()->assertJsonPath('data.status', 'revoked');

        // Spatie permissions preserved cleanly
        $this->assertTrue($hrUser->fresh()->hasPermissionTo(SystemPermission::ARCHIVE_VIEW->value));
        $this->assertTrue($hrUser->fresh()->hasPermissionTo(SystemPermission::SHARED_LINKS_MANAGE->value));
    }

    private function uploadMockedFile(
        int $folderId,
        string $originalName,
        string $mimeType,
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

        $confirmRes = $this->postJson('/api/v1/archive/files/confirm', [
            'folder_id' => $folderId,
            'files' => [
                [
                    'storage_key' => $storageKey,
                    'original_name' => $originalName,
                    'mime_type' => $mimeType,
                    'size' => $sizeBytes,
                ],
            ],
        ])->assertCreated();

        return File::findOrFail((int) $confirmRes->json('data.files.0.id'));
    }
}
