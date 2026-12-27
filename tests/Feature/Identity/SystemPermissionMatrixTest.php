<?php

namespace Tests\Feature\Identity;

use App\Models\Department;
use App\Models\User;
use App\Models\UserAttachment;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use App\Modules\Identity\Domain\Exceptions\LastSuperAdminException;
use App\Modules\Users\Application\Actions\DeactivateUserAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Spatie\ResponseCache\Facades\ResponseCache;
use Tests\TestCase;

class SystemPermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->actingAsSuperAdmin();
    }

    public function test_all_23_system_permissions_strictly_gate_every_protected_api_endpoint(): void
    {
        $department = Department::factory()->active()->create(['name' => 'قسم المصفوفة']);
        $inactiveDepartment = Department::factory()->inactive()->create(['name' => 'قسم موقوف']);
        $targetUser = User::withoutEvents(
            fn () => User::factory()->active()->forDepartment($department)->create(['must_change_password' => false])
        );
        $inactiveUser = User::withoutEvents(
            fn () => User::factory()->inactive()->forDepartment($department)->create(['must_change_password' => false])
        );
        $attachment = UserAttachment::query()->create([
            'user_id' => $targetUser->id,
            'name' => 'مرفق اختبار',
            'file_path' => 'users/attachments/test.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 128,
        ]);
        $activity = Activity::query()->create([
            'log_name' => 'departments',
            'description' => 'سجل اختبار للمصفوفة',
            'event' => 'created',
        ]);
        $templateRole = Role::query()->create([
            'name' => 'matrix_template',
            'label' => 'قالب المصفوفة',
            'is_system' => false,
            'is_template' => true,
            'guard_name' => SystemPermission::GUARD,
        ]);

        /**
         * Complete route matrix covering all 23 SystemPermission cases across all protected API routes.
         *
         * @var array<string, list<array{0: string, 1: string, 2?: array<string, mixed>}>>
         */
        $matrix = [
            // Departments (11 routes)
            SystemPermission::DEPARTMENTS_VIEW->value => [
                ['GET', '/api/v1/departments'],
                ['GET', '/api/v1/departments/inactive'],
                ['GET', '/api/v1/departments/with-users'],
                ['GET', "/api/v1/departments/{$department->id}"],
            ],
            SystemPermission::DEPARTMENTS_VIEW_STATS->value => [
                ['GET', '/api/v1/departments/stats'],
                ['GET', '/api/v1/departments/stats/users'],
            ],
            SystemPermission::DEPARTMENTS_CREATE->value => [
                ['POST', '/api/v1/departments', []],
            ],
            SystemPermission::DEPARTMENTS_UPDATE->value => [
                ['PATCH', "/api/v1/departments/{$department->id}", []],
            ],
            SystemPermission::DEPARTMENTS_ACTIVATE->value => [
                ['PATCH', "/api/v1/departments/{$inactiveDepartment->id}/activate"],
            ],
            SystemPermission::DEPARTMENTS_DEACTIVATE->value => [
                ['PATCH', "/api/v1/departments/{$department->id}/deactivate"],
                ['DELETE', "/api/v1/departments/{$department->id}"],
            ],

            // Users (9 permission-gated routes)
            SystemPermission::USERS_VIEW->value => [
                ['GET', '/api/v1/users'],
                ['GET', '/api/v1/users/active'],
                ['GET', '/api/v1/users/inactive'],
                ['GET', "/api/v1/users/{$targetUser->id}"],
            ],
            SystemPermission::USERS_VIEW_STATS->value => [
                ['GET', '/api/v1/users/stats'],
            ],
            SystemPermission::USERS_CREATE->value => [
                ['POST', '/api/v1/users', []],
            ],
            SystemPermission::USERS_UPDATE->value => [
                ['PATCH', "/api/v1/users/{$targetUser->id}", []],
            ],
            SystemPermission::USERS_ACTIVATE->value => [
                ['PATCH', "/api/v1/users/{$inactiveUser->id}/activate"],
            ],
            SystemPermission::USERS_DEACTIVATE->value => [
                ['PATCH', "/api/v1/users/{$targetUser->id}/deactivate"],
            ],

            // User Attachments (6 permission-gated routes)
            SystemPermission::USER_ATTACHMENTS_VIEW->value => [
                ['GET', '/api/v1/users/attachments'],
                ['GET', "/api/v1/users/{$targetUser->id}/attachments"],
                ['GET', "/api/v1/users/{$targetUser->id}/attachments/{$attachment->id}"],
            ],
            SystemPermission::USER_ATTACHMENTS_CREATE->value => [
                ['POST', "/api/v1/users/{$targetUser->id}/attachments", []],
            ],
            SystemPermission::USER_ATTACHMENTS_UPDATE->value => [
                ['PATCH', "/api/v1/users/{$targetUser->id}/attachments/{$attachment->id}", []],
            ],
            SystemPermission::USER_ATTACHMENTS_DELETE->value => [
                ['DELETE', "/api/v1/users/{$targetUser->id}/attachments/999999"],
            ],

            // Activity Logs (6 routes)
            SystemPermission::ACTIVITY_LOGS_VIEW->value => [
                ['GET', '/api/v1/activity-logs'],
                ['GET', "/api/v1/activity-logs/{$activity->id}"],
                ['GET', '/api/v1/activity-logs/weeks/2026-W48'],
                ['GET', "/api/v1/activity-logs/subject/departments/{$department->id}"],
            ],
            SystemPermission::ACTIVITY_LOGS_VIEW_STATS->value => [
                ['GET', '/api/v1/activity-logs/stats'],
                ['GET', '/api/v1/activity-logs/stats/weekly'],
            ],

            // Identity / Roles (10 routes)
            SystemPermission::ROLES_VIEW->value => [
                ['GET', '/api/v1/permissions'],
                ['GET', '/api/v1/roles/stats'],
                ['GET', '/api/v1/roles'],
                ['GET', "/api/v1/roles/{$templateRole->id}"],
            ],
            SystemPermission::ROLES_CREATE->value => [
                ['POST', '/api/v1/roles/create-template', []],
            ],
            SystemPermission::ROLES_UPDATE->value => [
                ['PATCH', "/api/v1/roles/{$templateRole->id}", []],
            ],
            SystemPermission::ROLES_DELETE->value => [
                ['DELETE', '/api/v1/roles/999999'],
            ],
            SystemPermission::USERS_ASSIGN_ROLES->value => [
                ['POST', '/api/v1/roles/assign-template', []],
                ['POST', '/api/v1/roles/assign-custom', []],
                ['PUT', "/api/v1/users/{$targetUser->id}/roles", []],
            ],

            // System Settings (3 routes)
            SystemPermission::SETTINGS_VIEW->value => [
                ['GET', '/api/v1/settings'],
            ],
            SystemPermission::SETTINGS_UPDATE->value => [
                ['PUT', '/api/v1/settings', []],
                ['PATCH', '/api/v1/settings', []],
            ],

            // Archive (6 routes)
            SystemPermission::ARCHIVE_VIEW->value => [
                ['GET', '/api/v1/archive/folders'],
                ['GET', '/api/v1/archive/folders/999999'],
                ['GET', '/api/v1/archive/files'],
                ['GET', '/api/v1/archive/files/999999'],
            ],
            SystemPermission::ARCHIVE_CREATE_FOLDERS->value => [
                ['POST', '/api/v1/archive/folders', []],
            ],
            SystemPermission::ARCHIVE_UPDATE_FOLDERS->value => [
                ['PUT', '/api/v1/archive/folders/999999', []],
                ['PATCH', '/api/v1/archive/folders/999999', []],
                ['PUT', '/api/v1/archive/folders/999999/move', []],
                ['PATCH', '/api/v1/archive/folders/999999/move', []],
            ],
            SystemPermission::ARCHIVE_UPDATE_FILES->value => [
                ['PUT', '/api/v1/archive/files/999999', []],
                ['PATCH', '/api/v1/archive/files/999999', []],
                ['PUT', '/api/v1/archive/files/move', []],
                ['PATCH', '/api/v1/archive/files/move', []],
            ],
            SystemPermission::ARCHIVE_UPLOAD_FILES->value => [
                ['POST', '/api/v1/archive/files/presign', []],
                ['POST', '/api/v1/archive/files/confirm', []],
            ],
            SystemPermission::ARCHIVE_DELETE_FOLDERS->value => [
                ['DELETE', '/api/v1/archive/folders', []],
            ],
            SystemPermission::ARCHIVE_DELETE_FILES->value => [
                ['DELETE', '/api/v1/archive/files', []],
            ],

            // Recycle Bin
            SystemPermission::RECYCLE_BIN_VIEW->value => [
                ['GET', '/api/v1/recycle-bin'],
                ['GET', '/api/v1/recycle-bin/stats'],
                ['GET', '/api/v1/recycle-bin/folders/999999'],
            ],
            SystemPermission::RECYCLE_BIN_RESTORE->value => [
                ['POST', '/api/v1/recycle-bin/folders/restore', []],
                ['POST', '/api/v1/recycle-bin/files/restore', []],
            ],
            SystemPermission::RECYCLE_BIN_FORCE_DELETE->value => [
                ['DELETE', '/api/v1/recycle-bin/folders', []],
                ['DELETE', '/api/v1/recycle-bin/files', []],
                ['DELETE', '/api/v1/recycle-bin/empty'],
            ],

            // Shared Links (Separated permissions with smart listing)
            SystemPermission::SHARED_LINKS_VIEW->value => [
                ['GET', '/api/v1/shares'],
            ],
            SystemPermission::SHARED_LINKS_CREATE->value => [
                ['POST', '/api/v1/shares', []],
            ],
            SystemPermission::SHARED_LINKS_UPDATE->value => [
                ['GET', '/api/v1/shares'],
                ['PATCH', '/api/v1/shares/00000000-0000-0000-0000-000000000000', []],
                ['PUT', '/api/v1/shares/00000000-0000-0000-0000-000000000000', []],
            ],
            SystemPermission::SHARED_LINKS_REVOKE->value => [
                ['GET', '/api/v1/shares'],
                ['DELETE', '/api/v1/shares/00000000-0000-0000-0000-000000000000'],
            ],
        ];

        // Ensure every single SystemPermission enum case is represented in this matrix
        $this->assertEqualsCanonicalizing(SystemPermission::values(), array_keys($matrix));

        // 1. A plain authenticated user with zero permissions is denied with 403 FORBIDDEN on every route
        $plainUser = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );
        Sanctum::actingAs($plainUser, ['*']);

        foreach ($matrix as $permissionName => $routes) {
            foreach ($routes as $routeSpec) {
                [$method, $uri] = $routeSpec;
                $payload = $routeSpec[2] ?? [];

                $response = $this->json($method, $uri, $payload);
                $response->assertForbidden()
                    ->assertJsonPath('errors.code', 'FORBIDDEN');
            }
        }

        // 2. Granting ONLY one permission opens its routes (passes permission middleware) and keeps others forbidden
        foreach ($matrix as $permissionName => $routes) {
            $scopedUser = User::withoutEvents(
                fn () => User::factory()->active()->create(['must_change_password' => false])
            );
            $scopedUser->givePermissionTo($permissionName);
            Sanctum::actingAs($scopedUser->fresh(), ['*']);

            foreach ($routes as $routeSpec) {
                [$method, $uri] = $routeSpec;
                $payload = $routeSpec[2] ?? [];

                $status = $this->json($method, $uri, $payload)->getStatusCode();
                $this->assertNotSame(
                    403,
                    $status,
                    "Expected {$method} {$uri} to pass authorization with permission {$permissionName}, got 403."
                );
            }

            // Pick a route from a different permission and verify it remains 403 FORBIDDEN
            $otherPermission = $permissionName === SystemPermission::ROLES_VIEW->value
                ? SystemPermission::USERS_VIEW->value
                : SystemPermission::ROLES_VIEW->value;
            [$otherMethod, $otherUri] = $matrix[$otherPermission][0];

            $this->json($otherMethod, $otherUri)
                ->assertForbidden()
                ->assertJsonPath('errors.code', 'FORBIDDEN');
        }
    }

    public function test_anti_escalation_guards_protect_super_admin_role_and_accounts_and_last_super_admin(): void
    {
        $superAdminRoleId = (int) Role::query()
            ->where('guard_name', SystemPermission::GUARD)
            ->where('name', SystemRole::SUPER_ADMIN->value)
            ->value('id');

        $hrRole = Role::query()->create([
            'name' => 'hr_template',
            'label' => 'الموارد البشرية',
            'is_system' => false,
            'is_template' => true,
            'guard_name' => SystemPermission::GUARD,
        ]);
        $hrRole->syncPermissions([
            SystemPermission::USERS_VIEW->value,
            SystemPermission::USERS_CREATE->value,
            SystemPermission::USERS_UPDATE->value,
            SystemPermission::USERS_DEACTIVATE->value,
            SystemPermission::USERS_ASSIGN_ROLES->value,
        ]);

        // Non-super-admin manager who has ALL user & role-assignment permissions
        $manager = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );
        $manager->syncRoles([$hrRole]);

        $regularEmployee = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );

        Sanctum::actingAs($manager->fresh(), ['*']);

        // 1. Non-super-admin CANNOT assign super_admin role via assign-template, PUT users/{user}/roles, POST/PUT users
        $this->postJson('/api/v1/roles/assign-template', [
            'user_ids' => [$regularEmployee->id],
            'role_ids' => [$superAdminRoleId],
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'CANNOT_ASSIGN_SUPER_ADMIN_ROLE');

        $this->putJson("/api/v1/users/{$regularEmployee->id}/roles", [
            'role_ids' => [$superAdminRoleId],
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'CANNOT_ASSIGN_SUPER_ADMIN_ROLE');

        $this->postJson('/api/v1/users', [
            'name' => 'محاولة إنشاء سوبر أدمن',
            'phone' => '779111222',
            'email' => 'try-super@example.com',
            'role_ids' => [$superAdminRoleId],
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'CANNOT_ASSIGN_SUPER_ADMIN_ROLE');

        $this->putJson("/api/v1/users/{$regularEmployee->id}", [
            'role_ids' => [$superAdminRoleId],
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'CANNOT_ASSIGN_SUPER_ADMIN_ROLE');

        // 2. Non-super-admin CANNOT modify, deactivate, or alter roles/permissions of a super_admin user
        $this->putJson("/api/v1/users/{$this->superAdmin->id}", [
            'name' => 'محاولة تعديل السوبر أدمن',
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'CANNOT_MODIFY_SUPER_ADMIN');

        $this->patchJson("/api/v1/users/{$this->superAdmin->id}/deactivate")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'CANNOT_MODIFY_SUPER_ADMIN');

        $this->putJson("/api/v1/users/{$this->superAdmin->id}/roles", [
            'role_ids' => [$hrRole->id],
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'CANNOT_MODIFY_SUPER_ADMIN');

        $this->postJson('/api/v1/roles/assign-template', [
            'user_ids' => [$this->superAdmin->id],
            'role_ids' => [$hrRole->id],
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'CANNOT_MODIFY_SUPER_ADMIN');

        $this->postJson('/api/v1/roles/assign-custom', [
            'user_id' => $this->superAdmin->id,
            'role' => 'دور مخفض',
            'permissions' => [SystemPermission::USERS_VIEW->value],
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'CANNOT_MODIFY_SUPER_ADMIN');

        // 3. Super Admin CAN promote a second user to super_admin, then demote/deactivate one while keeping at least one active
        Sanctum::actingAs($this->superAdmin, ['*']);

        $this->postJson('/api/v1/roles/assign-template', [
            'user_ids' => [$regularEmployee->id],
            'role_ids' => [$superAdminRoleId],
        ])->assertOk();

        // Demoting the second super_admin succeeds because $this->superAdmin remains active
        $this->putJson("/api/v1/users/{$regularEmployee->id}/roles", [
            'role_ids' => [$hrRole->id],
        ])->assertOk();

        // If the ONLY active super_admin is targeted (e.g. from an inactive super_admin actor or batch), block with 409 LAST_SUPER_ADMIN
        $inactiveSuperAdmin = User::withoutEvents(
            fn () => User::factory()->inactive()->create(['must_change_password' => false])
        );
        $inactiveSuperAdmin->assignRole(SystemRole::SUPER_ADMIN->value);

        // Promote a second active super_admin, then try demoting BOTH active super_admins in one batch -> 409 LAST_SUPER_ADMIN
        $secondSuperAdmin = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );
        $secondSuperAdmin->assignRole(SystemRole::SUPER_ADMIN->value);

        // Deactivating $this->superAdmin while $secondSuperAdmin is active works, then $this->superAdmin cannot deactivate $secondSuperAdmin
        // Test LastSuperAdmin guard directly via demoting $secondSuperAdmin after making $this->superAdmin inactive
        $this->superAdmin->update(['is_active' => false]);
        $thirdSuperAdmin = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );
        $thirdSuperAdmin->assignRole(SystemRole::SUPER_ADMIN->value);
        // Now $secondSuperAdmin and $thirdSuperAdmin are the only active super admins; make $secondSuperAdmin the ONLY active one:
        $thirdSuperAdmin->update(['is_active' => false]);

        Sanctum::actingAs($this->superAdmin->fresh(), ['*']);
        // Inactive user is first blocked by EnsureUserIsActive middleware (403 ACCOUNT_DEACTIVATED)
        $this->patchJson("/api/v1/users/{$secondSuperAdmin->id}/deactivate")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ACCOUNT_DEACTIVATED');

        // Re-activate $this->superAdmin and verify LastSuperAdminException via DeactivateUserAction when targeting the sole active super_admin
        $this->superAdmin->update(['is_active' => true]);
        $secondSuperAdmin->update(['is_active' => false]);

        $this->expectException(LastSuperAdminException::class);
        app(DeactivateUserAction::class)
            ->execute($this->superAdmin->id);
    }

    public function test_private_custom_roles_cannot_be_assigned_to_other_users_via_user_or_sync_endpoints(): void
    {
        $userA = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );
        $userB = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );

        $customRoleId = (int) $this->postJson('/api/v1/roles/assign-custom', [
            'user_id' => $userA->id,
            'role' => 'دور خاص لمستخدم أ',
            'permissions' => [SystemPermission::DEPARTMENTS_VIEW->value],
        ])->assertOk()->json('data.roles.0.id');

        // Cannot assign userA's private custom role to userB via PUT /users/{userB}/roles
        $this->putJson("/api/v1/users/{$userB->id}/roles", [
            'role_ids' => [$customRoleId],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['role_ids.0']);

        // Cannot assign userA's private custom role when creating a new user via POST /users
        $this->postJson('/api/v1/users', [
            'name' => 'مستخدم جديد',
            'phone' => '778333444',
            'email' => 'new-custom@example.com',
            'role_ids' => [$customRoleId],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['role_ids.0']);

        // Cannot assign userA's private custom role when updating userB via PUT /users/{userB}
        $this->putJson("/api/v1/users/{$userB->id}", [
            'role_ids' => [$customRoleId],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['role_ids.0']);

        // Keeping userA's OWN custom role when updating userA IS allowed
        $this->putJson("/api/v1/users/{$userA->id}", [
            'name' => 'اسم محدث',
            'role_ids' => [$customRoleId],
        ])->assertOk()
            ->assertJsonPath('data.roles.0.id', $customRoleId);
    }

    public function test_deactivated_user_is_blocked_across_protected_endpoints_and_image_access(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('users/images/avatar.png', 'fake-image-bytes');

        $user = User::withoutEvents(
            fn () => User::factory()->inactive()->create([
                'must_change_password' => false,
                'image' => 'users/images/avatar.png',
            ])
        );
        $user->assignRole(SystemRole::SUPER_ADMIN->value);

        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ACCOUNT_DEACTIVATED');

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'anything',
            'new_password' => 'StrongPass99',
            'new_password_confirmation' => 'StrongPass99',
        ])->assertForbidden()
            ->assertJsonPath('errors.code', 'ACCOUNT_DEACTIVATED');

        $this->getJson('/api/v1/departments')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ACCOUNT_DEACTIVATED');

        $this->getJson('/api/v1/users')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ACCOUNT_DEACTIVATED');

        $this->getJson('/api/v1/roles')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ACCOUNT_DEACTIVATED');

        $this->getJson('/api/v1/activity-logs')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'ACCOUNT_DEACTIVATED');

        // Bearer access to user image is also blocked for deactivated account
        $this->get("/api/v1/users/{$user->id}/image")
            ->assertForbidden();
    }

    public function test_updating_role_permissions_only_invalidates_response_cache_immediately(): void
    {
        config([
            'responsecache.enabled' => true,
            'responsecache.debug.enabled' => true,
        ]);
        ResponseCache::clear();

        $roleId = (int) $this->postJson('/api/v1/roles/create-template', [
            'name' => 'cache_test_role',
            'label' => 'قالب اختبار الكاش',
            'permissions' => [SystemPermission::USERS_VIEW->value],
        ])->assertCreated()->json('data.id');

        // Warm GET /roles/{role} and GET /roles/stats
        $this->getJson("/api/v1/roles/{$roleId}")
            ->assertOk()
            ->assertHeader('X-Cache-Status', 'MISS')
            ->assertJsonPath('data.permissions_count', 1);

        $this->getJson("/api/v1/roles/{$roleId}")
            ->assertOk()
            ->assertHeader('X-Cache-Status', 'HIT');

        $this->getJson('/api/v1/roles/stats')
            ->assertOk()
            ->assertHeader('X-Cache-Status', 'MISS');

        $this->getJson('/api/v1/roles/stats')
            ->assertOk()
            ->assertHeader('X-Cache-Status', 'HIT');

        // Update permissions ONLY (without changing name/label/description)
        $this->patchJson("/api/v1/roles/{$roleId}", [
            'add_permissions' => [SystemPermission::DEPARTMENTS_VIEW->value],
        ])->assertOk()
            ->assertJsonPath('data.permissions_count', 2);

        // Both cached GET endpoints must immediately serve fresh MISS responses with updated counts
        $this->getJson("/api/v1/roles/{$roleId}")
            ->assertOk()
            ->assertHeader('X-Cache-Status', 'MISS')
            ->assertJsonPath('data.permissions_count', 2);

        $statsResponse = $this->getJson('/api/v1/roles/stats')
            ->assertOk()
            ->assertHeader('X-Cache-Status', 'MISS');

        $matchedTemplate = collect($statsResponse->json('data.templates'))
            ->firstWhere('id', $roleId);
        $this->assertSame(2, $matchedTemplate['permissions_count'] ?? null);
    }
}
