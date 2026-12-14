<?php

namespace Tests\Feature\Home;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\ResponseCache\Facades\ResponseCache;
use Tests\TestCase;

class HomeStatsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_stats_returns_system_wide_counts_for_all_active_employees(): void
    {
        ResponseCache::clear();

        $activeDeptA = Department::factory()->active()->create(['name' => 'قسم التعليم']);
        $activeDeptB = Department::factory()->active()->create(['name' => 'قسم المشاريع']);
        $inactiveDept = Department::factory()->inactive()->create(['name' => 'قسم موقوف']);

        // Plain active employee with no special permissions + another active user inactive in their department
        $plainEmployee = User::withoutEvents(
            fn () => User::factory()->active()->forDepartment($activeDeptA)->create(['must_change_password' => false])
        );
        $deptInactiveEmployee = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );
        $deptInactiveEmployee->departments()->attach($activeDeptB->id, ['is_active' => false]);

        User::withoutEvents(
            fn () => User::factory()->inactive()->forDepartment($activeDeptA)->create(['must_change_password' => false])
        );

        // Root archive folder (excluded from folders_count)
        $rootFolder = Folder::query()->create([
            'name' => 'wadi-alain-archive',
            'parent_id' => null,
            'department_id' => null,
            'created_by' => $plainEmployee->id,
        ]);

        // 2 active folders + 1 soft-deleted folder
        $deptFolder = Folder::query()->create([
            'name' => 'قسم التعليم',
            'parent_id' => $rootFolder->id,
            'department_id' => $activeDeptA->id,
            'created_by' => $plainEmployee->id,
        ]);
        $generalSubFolder = Folder::query()->create([
            'name' => 'اللوائح العامة',
            'parent_id' => $rootFolder->id,
            'department_id' => null,
            'created_by' => $plainEmployee->id,
        ]);
        $trashedFolder = Folder::query()->create([
            'name' => 'مجلد محذوف',
            'parent_id' => $rootFolder->id,
            'department_id' => $activeDeptB->id,
            'created_by' => $plainEmployee->id,
        ]);
        $trashedFolder->delete();

        // 4 active uploaded files (2 docs, 1 image, 1 video/other) + pending + failed + trashed uploaded file
        File::query()->create([
            'original_name' => 'report-a.pdf',
            'storage_key' => 'wadi-alain-archive/a.pdf',
            'bucket' => 'test-bucket',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'status' => File::STATUS_UPLOADED,
            'size' => 1024,
            'folder_id' => $deptFolder->id,
            'uploaded_by' => $plainEmployee->id,
        ]);
        File::query()->create([
            'original_name' => 'budget.xlsx',
            'storage_key' => 'wadi-alain-archive/budget.xlsx',
            'bucket' => 'test-bucket',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'extension' => 'xlsx',
            'status' => File::STATUS_UPLOADED,
            'size' => 2048,
            'folder_id' => $generalSubFolder->id,
            'uploaded_by' => $plainEmployee->id,
        ]);
        File::query()->create([
            'original_name' => 'banner.png',
            'storage_key' => 'wadi-alain-archive/banner.png',
            'bucket' => 'test-bucket',
            'mime_type' => 'image/png',
            'extension' => 'png',
            'status' => File::STATUS_UPLOADED,
            'size' => 4096,
            'folder_id' => $generalSubFolder->id,
            'uploaded_by' => $plainEmployee->id,
        ]);
        File::query()->create([
            'original_name' => 'briefing.mp4',
            'storage_key' => 'wadi-alain-archive/briefing.mp4',
            'bucket' => 'test-bucket',
            'mime_type' => 'video/mp4',
            'extension' => 'mp4',
            'status' => File::STATUS_UPLOADED,
            'size' => 8192,
            'folder_id' => $deptFolder->id,
            'uploaded_by' => $plainEmployee->id,
        ]);
        File::query()->create([
            'original_name' => 'pending.pdf',
            'storage_key' => 'wadi-alain-archive/pending.pdf',
            'bucket' => 'test-bucket',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'status' => File::STATUS_PENDING,
            'size' => 512,
            'folder_id' => $deptFolder->id,
            'uploaded_by' => $plainEmployee->id,
        ]);
        File::query()->create([
            'original_name' => 'failed.jpg',
            'storage_key' => 'wadi-alain-archive/failed.jpg',
            'bucket' => 'test-bucket',
            'mime_type' => 'image/jpeg',
            'extension' => 'jpg',
            'status' => File::STATUS_FAILED,
            'size' => 512,
            'folder_id' => $deptFolder->id,
            'uploaded_by' => $plainEmployee->id,
        ]);
        $trashedFile = File::query()->create([
            'original_name' => 'deleted.pdf',
            'storage_key' => 'wadi-alain-archive/deleted.pdf',
            'bucket' => 'test-bucket',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'status' => File::STATUS_UPLOADED,
            'size' => 4096,
            'folder_id' => $deptFolder->id,
            'uploaded_by' => $plainEmployee->id,
        ]);
        $trashedFile->delete();

        Sanctum::actingAs($plainEmployee, ['*']);

        $this->getJson('/api/v1/home/stats')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم جلب إحصائيات الصفحة الرئيسية بنجاح.')
            ->assertJsonPath('data.archived_files_count', 4)
            ->assertJsonPath('data.folders_count', 2)
            ->assertJsonPath('data.active_departments_count', 2)
            ->assertJsonPath('data.users_count', 3)
            ->assertJsonPath('data.users_comparing', [
                'active_users' => 2,
                'inactive_users' => 1,
            ])
            ->assertJsonPath('data.files_in_archive', [
                'total_files' => 4,
                'files' => 2,
                'images' => 1,
                'other_files' => 1,
            ])
            ->assertJsonPath('data.departments', [
                [
                    'id' => $activeDeptA->id,
                    'name' => 'قسم التعليم',
                    'is_active' => true,
                    'users_count' => 1,
                    'files_count' => 2,
                ],
                [
                    'id' => $activeDeptB->id,
                    'name' => 'قسم المشاريع',
                    'is_active' => true,
                    'users_count' => 1,
                    'files_count' => 0,
                ],
                [
                    'id' => $inactiveDept->id,
                    'name' => 'قسم موقوف',
                    'is_active' => false,
                    'users_count' => 0,
                    'files_count' => 0,
                ],
            ])
            ->assertJsonCount(7, 'data.activitylog_weekly_stats.days');

        // Employee inactive inside their department but active system-wide also sees global stats
        Sanctum::actingAs($deptInactiveEmployee, ['*']);

        $this->getJson('/api/v1/home/stats')
            ->assertOk()
            ->assertJsonPath('data.archived_files_count', 4)
            ->assertJsonPath('data.folders_count', 2)
            ->assertJsonPath('data.active_departments_count', 2)
            ->assertJsonPath('data.users_count', 3)
            ->assertJsonPath('data.users_comparing', [
                'active_users' => 2,
                'inactive_users' => 1,
            ])
            ->assertJsonPath('data.files_in_archive', [
                'total_files' => 4,
                'files' => 2,
                'images' => 1,
                'other_files' => 1,
            ])
            ->assertJsonCount(3, 'data.departments')
            ->assertJsonCount(7, 'data.activitylog_weekly_stats.days');
    }

    public function test_home_stats_aggregates_department_files_including_nested_subfolders(): void
    {
        ResponseCache::clear();

        $activeDept = Department::factory()->active()->create(['name' => 'قسم المالية']);
        $inactiveDept = Department::factory()->inactive()->create(['name' => 'قسم الأرشيف القديم']);

        $employee = User::withoutEvents(
            fn () => User::factory()->active()->forDepartment($activeDept)->create(['must_change_password' => false])
        );
        $secondEmployee = User::withoutEvents(
            fn () => User::factory()->inactive()->forDepartment($activeDept)->create(['must_change_password' => false])
        );
        $secondEmployee->departments()->attach($inactiveDept->id, ['is_active' => false]);

        $rootFolder = Folder::query()->create([
            'name' => 'wadi-alain-archive',
            'parent_id' => null,
            'department_id' => null,
            'created_by' => $employee->id,
        ]);
        $deptMainFolder = Folder::query()->create([
            'name' => 'قسم المالية',
            'parent_id' => $rootFolder->id,
            'department_id' => $activeDept->id,
            'created_by' => $employee->id,
        ]);
        $subFolder = Folder::query()->create([
            'name' => '2026',
            'parent_id' => $deptMainFolder->id,
            'department_id' => $activeDept->id,
            'created_by' => $employee->id,
        ]);
        $deepSubFolder = Folder::query()->create([
            'name' => 'رواتب',
            'parent_id' => $subFolder->id,
            'department_id' => $activeDept->id,
            'created_by' => $employee->id,
        ]);
        $trashedSubFolder = Folder::query()->create([
            'name' => 'مسودات محذوفة',
            'parent_id' => $deptMainFolder->id,
            'department_id' => $activeDept->id,
            'created_by' => $employee->id,
        ]);
        $trashedSubFolder->delete();

        // Direct file in department parent folder + nested subfolder + deep subfolder
        foreach ([$deptMainFolder, $subFolder, $deepSubFolder] as $index => $folder) {
            File::query()->create([
                'original_name' => "finance-{$index}.pdf",
                'storage_key' => "wadi-alain-archive/finance-{$index}.pdf",
                'bucket' => 'test-bucket',
                'mime_type' => 'application/pdf',
                'extension' => 'pdf',
                'status' => File::STATUS_UPLOADED,
                'size' => 1024,
                'folder_id' => $folder->id,
                'uploaded_by' => $employee->id,
            ]);
        }

        // File inside soft-deleted subfolder + soft-deleted file in active folder must be excluded
        File::query()->create([
            'original_name' => 'in-trashed-folder.pdf',
            'storage_key' => 'wadi-alain-archive/in-trashed-folder.pdf',
            'bucket' => 'test-bucket',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'status' => File::STATUS_UPLOADED,
            'size' => 1024,
            'folder_id' => $trashedSubFolder->id,
            'uploaded_by' => $employee->id,
        ]);

        Sanctum::actingAs($employee, ['*']);

        $this->getJson('/api/v1/home/stats')
            ->assertOk()
            ->assertJsonPath('data.departments', [
                [
                    'id' => $activeDept->id,
                    'name' => 'قسم المالية',
                    'is_active' => true,
                    'users_count' => 2,
                    'files_count' => 3,
                ],
                [
                    'id' => $inactiveDept->id,
                    'name' => 'قسم الأرشيف القديم',
                    'is_active' => false,
                    'users_count' => 1,
                    'files_count' => 0,
                ],
            ]);
    }

    public function test_home_stats_aggregates_current_week_activity_logs_by_arabic_day_and_resets_weekly(): void
    {
        ResponseCache::clear();

        $employee = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );
        Activity::query()->delete();

        $createLogAt = static function (string $timestamp, string $event) use ($employee): void {
            $activity = new Activity([
                'log_name' => 'default',
                'description' => "Test {$event}",
                'event' => $event,
                'causer_type' => User::class,
                'causer_id' => $employee->id,
                'properties' => [],
            ]);
            $activity->created_at = $timestamp;
            $activity->updated_at = $timestamp;
            $activity->saveQuietly();
        };

        // Outside current week (prior Friday) - excluded
        $createLogAt('2026-12-11 23:59:59', 'created');

        // Inside current week (Saturday 2026-12-12 -> Friday 2026-12-18)
        $createLogAt('2026-12-12 00:00:00', 'created');
        $createLogAt('2026-12-12 18:10:00', 'updated');
        $createLogAt('2026-12-13 15:30:00', 'activated');
        $createLogAt('2026-12-14 09:15:00', 'created');
        $createLogAt('2026-12-14 10:00:00', 'deactivated');
        $createLogAt('2026-12-14 11:00:00', 'deleted');
        $createLogAt('2026-12-14 14:20:00', 'login');

        // Next week (Saturday 2026-12-19) - excluded from current week
        $createLogAt('2026-12-19 00:00:00', 'created');

        Sanctum::actingAs($employee, ['*']);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC'));

            $this->getJson('/api/v1/home/stats')
                ->assertOk()
                ->assertJsonPath('data.activitylog_weekly_stats', [
                    'week_start' => '2026-12-12',
                    'week_end' => '2026-12-18',
                    'week_total' => 7,
                    'days' => [
                        ['day' => 'السبت', 'date' => '2026-12-12', 'total' => 2],
                        ['day' => 'الأحد', 'date' => '2026-12-13', 'total' => 1],
                        ['day' => 'الاثنين', 'date' => '2026-12-14', 'total' => 4],
                        ['day' => 'الثلاثاء', 'date' => '2026-12-15', 'total' => 0],
                        ['day' => 'الأربعاء', 'date' => '2026-12-16', 'total' => 0],
                        ['day' => 'الخميس', 'date' => '2026-12-17', 'total' => 0],
                        ['day' => 'الجمعة', 'date' => '2026-12-18', 'total' => 0],
                    ],
                ]);

            // Start of a new empty week automatically resets all 7 days to 0
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-26 00:00:05', 'UTC'));
            ResponseCache::clear();

            $this->getJson('/api/v1/home/stats')
                ->assertOk()
                ->assertJsonPath('data.activitylog_weekly_stats', [
                    'week_start' => '2026-12-26',
                    'week_end' => '2027-01-01',
                    'week_total' => 0,
                    'days' => [
                        ['day' => 'السبت', 'date' => '2026-12-26', 'total' => 0],
                        ['day' => 'الأحد', 'date' => '2026-12-27', 'total' => 0],
                        ['day' => 'الاثنين', 'date' => '2026-12-28', 'total' => 0],
                        ['day' => 'الثلاثاء', 'date' => '2026-12-29', 'total' => 0],
                        ['day' => 'الأربعاء', 'date' => '2026-12-30', 'total' => 0],
                        ['day' => 'الخميس', 'date' => '2026-12-31', 'total' => 0],
                        ['day' => 'الجمعة', 'date' => '2027-01-01', 'total' => 0],
                    ],
                ]);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_home_stats_enforces_auth_user_active_and_password_changed_guards(): void
    {
        $this->getJson('/api/v1/home/stats')->assertUnauthorized();

        $inactiveUser = User::withoutEvents(
            fn () => User::factory()->inactive()->create(['must_change_password' => false])
        );
        Sanctum::actingAs($inactiveUser, ['*']);
        $this->getJson('/api/v1/home/stats')->assertForbidden();

        $mustChangePasswordUser = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => true])
        );
        Sanctum::actingAs($mustChangePasswordUser, ['*']);
        $this->getJson('/api/v1/home/stats')->assertForbidden();
    }

    public function test_home_stats_cache_invalidates_when_entities_change(): void
    {
        ResponseCache::clear();

        $admin = $this->actingAsSuperAdmin();
        $dept = Department::factory()->active()->create(['name' => 'قسم الإدارة']);
        $root = Folder::query()->create([
            'name' => 'wadi-alain-archive',
            'parent_id' => null,
            'department_id' => null,
            'created_by' => $admin->id,
        ]);
        $sub = Folder::query()->create([
            'name' => 'عقود',
            'parent_id' => $root->id,
            'department_id' => $dept->id,
            'created_by' => $admin->id,
        ]);
        $file = File::query()->create([
            'original_name' => 'doc.pdf',
            'storage_key' => 'wadi-alain-archive/عقود/doc.pdf',
            'bucket' => 'test-bucket',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'status' => File::STATUS_UPLOADED,
            'size' => 1024,
            'folder_id' => $sub->id,
            'uploaded_by' => $admin->id,
        ]);

        // Initial cached response
        $initialResponse = $this->getJson('/api/v1/home/stats')
            ->assertOk()
            ->assertJsonPath('data.archived_files_count', 1)
            ->assertJsonPath('data.folders_count', 1)
            ->assertJsonPath('data.active_departments_count', 1)
            ->assertJsonPath('data.users_count', 1)
            ->assertJsonPath('data.users_comparing', [
                'active_users' => 1,
                'inactive_users' => 0,
            ])
            ->assertJsonPath('data.files_in_archive', [
                'total_files' => 1,
                'files' => 1,
                'images' => 0,
                'other_files' => 0,
            ])
            ->assertJsonPath('data.departments', [
                [
                    'id' => $dept->id,
                    'name' => 'قسم الإدارة',
                    'is_active' => true,
                    'users_count' => 0,
                    'files_count' => 1,
                ],
            ]);

        $initialWeeklyTotal = (int) $initialResponse->json('data.activitylog_weekly_stats.week_total');

        // Delete file via Archive API & create another folder & deactivate department
        $admin->givePermissionTo([
            SystemPermission::ARCHIVE_DELETE_FILES->value,
            SystemPermission::ARCHIVE_CREATE_FOLDERS->value,
            SystemPermission::DEPARTMENTS_DEACTIVATE->value,
        ]);
        Sanctum::actingAs($admin->fresh(), ['*']);

        $this->deleteJson('/api/v1/archive/files', ['file_id' => $file->id])->assertOk();
        $this->postJson('/api/v1/archive/folders', ['name' => 'تقارير عامة'])->assertCreated();
        $this->patchJson("/api/v1/departments/{$dept->id}/deactivate", ['confirm' => true])->assertOk();

        $updatedResponse = $this->getJson('/api/v1/home/stats')
            ->assertOk()
            ->assertJsonPath('data.archived_files_count', 0)
            ->assertJsonPath('data.folders_count', 2)
            ->assertJsonPath('data.active_departments_count', 0)
            ->assertJsonPath('data.users_count', 1)
            ->assertJsonPath('data.users_comparing', [
                'active_users' => 1,
                'inactive_users' => 0,
            ])
            ->assertJsonPath('data.files_in_archive', [
                'total_files' => 0,
                'files' => 0,
                'images' => 0,
                'other_files' => 0,
            ])
            ->assertJsonPath('data.departments', [
                [
                    'id' => $dept->id,
                    'name' => 'قسم الإدارة',
                    'is_active' => false,
                    'users_count' => 0,
                    'files_count' => 0,
                ],
            ]);

        $this->assertGreaterThan(
            $initialWeeklyTotal,
            (int) $updatedResponse->json('data.activitylog_weekly_stats.week_total')
        );
    }

    public function test_home_stats_aggregates_roles_templates_custom_and_permissions_counts(): void
    {
        ResponseCache::clear();

        $permA = Permission::query()->create(['name' => 'users.view', 'guard_name' => 'sanctum', 'group' => 'users', 'label' => 'عرض المستخدمين']);
        $permB = Permission::query()->create(['name' => 'archive.view', 'guard_name' => 'sanctum', 'group' => 'archive', 'label' => 'عرض الأرشيف']);
        Permission::query()->create(['name' => 'ignored.web', 'guard_name' => 'web', 'group' => 'general', 'label' => 'تجاهل']);

        $templateAdmin = Role::query()->create([
            'name' => 'super_admin',
            'label' => 'مدير النظام',
            'is_system' => true,
            'is_template' => true,
            'guard_name' => 'sanctum',
        ]);
        $templateAdmin->syncPermissions([$permA, $permB]);

        $templateReviewer = Role::query()->create([
            'name' => 'archive_reviewer',
            'label' => 'مراجع الأرشيف',
            'is_system' => false,
            'is_template' => true,
            'guard_name' => 'sanctum',
        ]);
        $templateReviewer->syncPermissions([$permB]);

        $customRole = Role::query()->create([
            'name' => 'custom-user-3',
            'label' => 'صلاحية مخصصة',
            'is_system' => false,
            'is_template' => false,
            'guard_name' => 'sanctum',
        ]);
        $customRole->syncPermissions([$permA]);

        Role::query()->create([
            'name' => 'web-only-role',
            'label' => 'دور غير تابع',
            'is_system' => false,
            'is_template' => true,
            'guard_name' => 'web',
        ]);

        $user1 = User::withoutEvents(fn () => User::factory()->active()->create(['must_change_password' => false]));
        $user2 = User::withoutEvents(fn () => User::factory()->active()->create(['must_change_password' => false]));
        $user3 = User::withoutEvents(fn () => User::factory()->active()->create(['must_change_password' => false]));

        $user1->assignRole($templateReviewer);
        $user2->assignRole($templateReviewer);
        $user3->assignRole($customRole);

        Sanctum::actingAs($user1, ['*']);

        $this->getJson('/api/v1/home/stats')
            ->assertOk()
            ->assertJsonPath('data.roles_stats', [
                'roles_count' => 3,
                'templates_count' => 2,
                'custom_roles_count' => 1,
                'permissions_count' => 2,
                'roles' => [
                    [
                        'id' => $templateReviewer->id,
                        'name' => 'archive_reviewer',
                        'label' => 'مراجع الأرشيف',
                        'is_template' => true,
                        'users_count' => 2,
                        'permissions_count' => 1,
                    ],
                    [
                        'id' => $customRole->id,
                        'name' => 'custom-user-3',
                        'label' => 'صلاحية مخصصة',
                        'is_template' => false,
                        'users_count' => 1,
                        'permissions_count' => 1,
                    ],
                    [
                        'id' => $templateAdmin->id,
                        'name' => 'super_admin',
                        'label' => 'مدير النظام',
                        'is_template' => true,
                        'users_count' => 0,
                        'permissions_count' => 2,
                    ],
                ],
            ]);
    }

    public function test_home_stats_returns_latest_three_activity_logs_with_full_details(): void
    {
        ResponseCache::clear();

        $actor = User::withoutEvents(
            fn () => User::factory()->active()->create([
                'name' => 'أحمد الإداري',
                'must_change_password' => false,
            ])
        );
        $dept = Department::factory()->active()->create(['name' => 'قسم المالية']);
        Activity::query()->delete();

        $createLog = static function (array $attributes): Activity {
            $activity = new Activity($attributes);
            $activity->saveQuietly();

            return $activity;
        };

        // 4 logs: oldest should be excluded, newest 3 returned in descending id order
        $createLog([
            'log_name' => 'auth',
            'description' => 'عملية قديمة مستبعدة',
            'event' => 'logged_in',
            'causer_type' => User::class,
            'causer_id' => $actor->id,
            'properties' => [],
        ]);
        $thirdNewest = $createLog([
            'log_name' => 'departments',
            'description' => 'تم إنشاء القسم (قسم المالية).',
            'event' => 'created',
            'subject_type' => Department::class,
            'subject_id' => $dept->id,
            'causer_type' => User::class,
            'causer_id' => $actor->id,
            'properties' => ['attributes' => ['name' => 'قسم المالية']],
        ]);
        $secondNewest = $createLog([
            'log_name' => 'archive',
            'description' => 'تم أرشفة ملف.',
            'event' => 'archived',
            'subject_type' => File::class,
            'subject_id' => 42,
            'causer_type' => User::class,
            'causer_id' => $actor->id,
            'properties' => ['file_name' => 'contract.pdf', 'size' => 2048],
        ]);
        $newest = $createLog([
            'log_name' => 'users',
            'description' => 'تم تحديث بيانات المستخدم.',
            'event' => 'updated',
            'subject_type' => User::class,
            'subject_id' => $actor->id,
            'causer_type' => User::class,
            'causer_id' => $actor->id,
            'properties' => ['old' => ['name' => 'أحمد'], 'attributes' => ['name' => 'أحمد الإداري']],
        ]);

        Sanctum::actingAs($actor, ['*']);

        $response = $this->getJson('/api/v1/home/stats')
            ->assertOk()
            ->assertJsonCount(3, 'data.recent_activities')
            ->assertJsonPath('data.recent_activities.0.id', $newest->id)
            ->assertJsonPath('data.recent_activities.0.module', 'users')
            ->assertJsonPath('data.recent_activities.0.event', 'تحديث')
            ->assertJsonPath('data.recent_activities.0.description', 'تم تحديث بيانات المستخدم.')
            ->assertJsonPath('data.recent_activities.0.subject', ['type' => 'User', 'id' => $actor->id])
            ->assertJsonPath('data.recent_activities.0.causer', ['type' => 'User', 'id' => $actor->id, 'name' => 'أحمد الإداري'])
            ->assertJsonPath('data.recent_activities.1.id', $secondNewest->id)
            ->assertJsonPath('data.recent_activities.1.event', 'أرشفة')
            ->assertJsonPath('data.recent_activities.1.properties', ['file_name' => 'contract.pdf', 'size' => 2048])
            ->assertJsonPath('data.recent_activities.2.id', $thirdNewest->id)
            ->assertJsonPath('data.recent_activities.2.event', 'إنشاء');

        $this->assertNotNull($response->json('data.recent_activities.0.created_at'));
        $this->assertNotNull($response->json('data.recent_activities.0.time_ago'));
    }
}
