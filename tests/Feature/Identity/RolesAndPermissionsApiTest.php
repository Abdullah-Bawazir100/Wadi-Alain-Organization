<?php

namespace Tests\Feature\Identity;

use App\Models\Department;
use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesAndPermissionsApiTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->actingAsSuperAdmin();
    }

    public function test_can_fetch_seeded_system_permissions_grouped_by_module_with_arabic_labels(): void
    {
        // Re-running seeder is idempotent
        $this->seed(RolesAndPermissionsSeeder::class);

        $response = $this->getJson('/api/v1/permissions');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم جلب الصلاحيات بنجاح.')
            ->assertJsonCount(9, 'data')
            ->assertJsonPath('data.0.group', 'users')
            ->assertJsonPath('data.0.label', 'إدارة المستخدمين')
            ->assertJsonPath('data.1.group', 'user_attachments')
            ->assertJsonPath('data.1.label', 'إدارة مرفقات المستخدمين')
            ->assertJsonPath('data.2.group', 'departments')
            ->assertJsonPath('data.2.label', 'إدارة الأقسام')
            ->assertJsonPath('data.3.group', 'activity_logs')
            ->assertJsonPath('data.3.label', 'سجل النشاط')
            ->assertJsonPath('data.4.group', 'roles')
            ->assertJsonPath('data.4.label', 'إدارة الأدوار والصلاحيات')
            ->assertJsonPath('data.5.group', 'settings')
            ->assertJsonPath('data.5.label', 'إعدادات النظام')
            ->assertJsonPath('data.6.group', 'archive')
            ->assertJsonPath('data.6.label', 'إدارة الأرشيف')
            ->assertJsonPath('data.7.group', 'recycle_bin')
            ->assertJsonPath('data.7.label', 'سلة المحذوفات')
            ->assertJsonPath('data.8.group', 'shared_links')
            ->assertJsonPath('data.8.label', 'مشاركة الملفات والمجلدات');

        $allPermissionNames = collect($response->json('data'))
            ->flatMap(fn (array $group) => collect($group['permissions'])->pluck('name'))
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing(SystemPermission::values(), $allPermissionNames);
    }

    public function test_can_create_list_show_update_and_delete_custom_role_and_protects_super_admin(): void
    {
        // 1. Rejects non-system permission names
        $this->postJson('/api/v1/roles/create-template', [
            'name' => 'invalid_role',
            'permissions' => ['non.existent.permission'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions.0']);

        // 2. Create custom role with valid system permissions
        $createResponse = $this->postJson('/api/v1/roles/create-template', [
            'name' => 'departments_supervisor',
            'label' => 'مشرف الأقسام',
            'description' => 'إدارة عرض وإضافة الأقسام فقط',
            'permissions' => [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::DEPARTMENTS_CREATE->value,
            ],
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'departments_supervisor')
            ->assertJsonPath('data.label', 'مشرف الأقسام')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.permissions_count', 2)
            ->assertJsonPath('data.users_count', 0);

        $roleId = $createResponse->json('data.id');

        // 3. List & search roles
        $this->getJson('/api/v1/roles?search='.urlencode('مشرف'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $roleId);

        // 4. Show role details
        $this->getJson("/api/v1/roles/{$roleId}")
            ->assertOk()
            ->assertJsonPath('data.id', $roleId)
            ->assertJsonCount(2, 'data.permissions');

        // 5. Update role: full sync with permissions, incremental add_permissions, and remove_permissions
        $this->putJson("/api/v1/roles/{$roleId}", [
            'label' => 'مشرف الأقسام المحدث',
            'permissions' => [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::DEPARTMENTS_UPDATE->value,
            ],
        ])->assertOk()
            ->assertJsonPath('data.label', 'مشرف الأقسام المحدث')
            ->assertJsonPath('data.permissions_count', 2);

        // Add permission WITHOUT losing existing permissions
        $this->patchJson("/api/v1/roles/{$roleId}", [
            'add_permissions' => [SystemPermission::USERS_VIEW->value],
        ])->assertOk()
            ->assertJsonPath('data.permissions_count', 3);

        // Remove only the added permission while keeping existing permissions
        $this->patchJson("/api/v1/roles/{$roleId}", [
            'remove_permissions' => [SystemPermission::USERS_VIEW->value],
        ])->assertOk()
            ->assertJsonPath('data.permissions_count', 2);

        // 6. Cannot update or delete super_admin system role -> 409
        $superAdminRole = Role::query()->where('name', SystemRole::SUPER_ADMIN->value)->firstOrFail();

        $this->putJson("/api/v1/roles/{$superAdminRole->id}", ['label' => 'اسم آخر'])
            ->assertConflict()
            ->assertJsonPath('message', 'لا يمكن تعديل أو حذف دور النظام الأساسي.');

        $this->deleteJson("/api/v1/roles/{$superAdminRole->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'لا يمكن تعديل أو حذف دور النظام الأساسي.');

        // 7. Assign role to a user -> cannot delete role while assigned -> 409
        $employee = User::withoutEvents(
            fn () => User::factory()->create(['must_change_password' => false])
        );

        $this->putJson("/api/v1/users/{$employee->id}/roles", [
            'role_ids' => [$roleId],
        ])->assertOk()
            ->assertJsonPath('data.roles.0.id', $roleId)
            ->assertJsonPath('data.roles.0.permissions', [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::DEPARTMENTS_UPDATE->value,
            ])
            ->assertJsonMissingPath('data.permissions');

        $this->deleteJson("/api/v1/roles/{$roleId}")
            ->assertConflict()
            ->assertJsonPath('errors.code', 'ROLE_HAS_ASSIGNED_USERS')
            ->assertJsonPath('errors.requires_confirmation', true)
            ->assertJsonPath('errors.users_count', 1);

        // Super admin remains protected even with confirm=true -> 409
        $this->deleteJson("/api/v1/roles/{$superAdminRole->id}?confirm=true")
            ->assertConflict()
            ->assertJsonPath('message', 'لا يمكن تعديل أو حذف دور النظام الأساسي.');

        // 8. Cannot modify own roles -> 409
        $this->putJson("/api/v1/users/{$this->superAdmin->id}/roles", [
            'role_ids' => [],
        ])->assertConflict()
            ->assertJsonPath('message', 'لا يمكنك تعديل أدوار حسابك الشخصي.');

        // 9. Confirm deleting assigned role -> detaches users and deletes role immediately
        $this->deleteJson("/api/v1/roles/{$roleId}?confirm=true")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.deleted_role_id', $roleId)
            ->assertJsonPath('data.detached_users_count', 1);

        $this->assertDatabaseMissing('roles', ['id' => $roleId]);
        $this->assertSame([], $employee->fresh()->roles->pluck('id')->all());

        // Detached employee immediately loses the deleted role's permissions
        Sanctum::actingAs($employee->fresh(), ['*']);
        $this->getJson('/api/v1/departments')->assertForbidden();

        // 10. Deleting an unassigned role succeeds directly without confirm
        Sanctum::actingAs($this->superAdmin, ['*']);
        $unusedRoleId = $this->postJson('/api/v1/roles/create-template', [
            'name' => 'unused_temp_role',
            'permissions' => [SystemPermission::DEPARTMENTS_VIEW->value],
        ])->assertCreated()->json('data.id');

        $this->deleteJson("/api/v1/roles/{$unusedRoleId}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.deleted_role_id', $unusedRoleId)
            ->assertJsonPath('data.detached_users_count', 0);

        $this->assertDatabaseMissing('roles', ['id' => $unusedRoleId]);

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'roles')
                ->where('event', 'created')
                ->exists()
        );
    }

    public function test_enforces_module_permissions_and_returns_roles_and_permissions_on_auth_endpoints(): void
    {
        $department = Department::factory()->active()->create(['name' => 'قسم التقنية']);

        // 1. User with NO roles is blocked with 403 across protected modules
        $plainUser = User::withoutEvents(
            fn () => User::factory()->create(['must_change_password' => false])
        );
        Sanctum::actingAs($plainUser, ['*']);

        $this->getJson('/api/v1/departments')
            ->assertForbidden()
            ->assertJsonPath('message', 'ليس لديك الصلاحية لتنفيذ هذا الإجراء.')
            ->assertJsonPath('errors.code', 'FORBIDDEN');

        $this->getJson('/api/v1/users')->assertForbidden();
        $this->getJson('/api/v1/users/attachments')->assertForbidden();
        $this->getJson('/api/v1/activity-logs')->assertForbidden();
        $this->getJson('/api/v1/roles')->assertForbidden();
        $this->getJson('/api/v1/permissions')->assertForbidden();

        // 2. Super admin creates a limited role (departments.view + departments.create + users.create ONLY)
        Sanctum::actingAs($this->superAdmin, ['*']);
        $limitedRoleId = $this->postJson('/api/v1/roles/create-template', [
            'name' => 'limited_operator',
            'label' => 'مشغل محدود',
            'permissions' => [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::DEPARTMENTS_CREATE->value,
                SystemPermission::USERS_CREATE->value,
            ],
        ])->assertCreated()->json('data.id');

        $this->putJson("/api/v1/users/{$plainUser->id}/roles", [
            'role_ids' => [$limitedRoleId],
        ])->assertOk();

        // 3. Switch to limited user -> allowed ONLY on granted endpoints
        $freshLimitedUser = $plainUser->fresh();
        Sanctum::actingAs($freshLimitedUser, ['*']);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.roles.0.name', 'limited_operator')
            ->assertJsonCount(3, 'data.roles.0.permissions')
            ->assertJsonMissingPath('data.permissions');

        $this->getJson('/api/v1/departments')->assertOk();
        $this->postJson('/api/v1/departments', ['name' => 'قسم مسموح'])->assertCreated();

        // Denied on endpoints not in their role
        $this->putJson("/api/v1/departments/{$department->id}", ['name' => 'تعديل غير مسموح'])->assertForbidden();
        $this->deleteJson("/api/v1/departments/{$department->id}")->assertForbidden();
        $this->getJson('/api/v1/departments/stats')->assertForbidden();
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->getJson('/api/v1/activity-logs')->assertForbidden();
        $this->getJson('/api/v1/roles')->assertForbidden();

        // Privilege escalation guard: has users.create, does NOT have users.assign-roles -> cannot pass role_ids
        $this->postJson('/api/v1/users', [
            'name' => 'محاولة تصعيد',
            'phone' => '770123456',
            'email' => 'escalate@example.com',
            'role_ids' => [$limitedRoleId],
        ])->assertForbidden();

        // Creating user WITHOUT role_ids works because they have users.create
        $this->postJson('/api/v1/users', [
            'name' => 'موظف عادي',
            'phone' => '770123457',
            'email' => 'regular@example.com',
        ])->assertCreated();

        // 4. Super Admin auth/me returns all system permissions inside super_admin role
        Sanctum::actingAs($this->superAdmin, ['*']);
        $mePermissions = $this->getJson('/api/v1/auth/me')->assertOk()->json('data.roles.0.permissions');
        $this->assertEqualsCanonicalizing(SystemPermission::values(), $mePermissions);
    }

    public function test_three_endpoints_create_template_assign_template_and_assign_custom_role_with_seeded_permissions(): void
    {
        // Endpoint 1: Create reusable HR template role
        $hrRoleId = $this->postJson('/api/v1/roles/create-template', [
            'name' => 'HR',
            'label' => 'الموارد البشرية',
            'description' => 'قالب صلاحيات جاهز لإدارة الموارد البشرية',
            'permissions' => [
                SystemPermission::USERS_VIEW->value,
                SystemPermission::USERS_CREATE->value,
                SystemPermission::USERS_DEACTIVATE->value,
            ],
        ])->assertCreated()->json('data.id');

        $rolesCountAfterTemplate = Role::query()->count();

        $userA = User::withoutEvents(fn () => User::factory()->create(['name' => 'موظف القالب', 'must_change_password' => false]));
        $userB = User::withoutEvents(fn () => User::factory()->create(['name' => 'موظف التخصيص', 'must_change_password' => false]));

        // Endpoint 2: Assign existing HR template to User A using user_ids + role_ids
        $this->postJson('/api/v1/roles/assign-template', [
            'user_ids' => [$userA->id],
            'role_ids' => [$hrRoleId],
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $userA->id)
            ->assertJsonPath('data.0.roles.0.name', 'HR')
            ->assertJsonPath('data.0.roles.0.is_template', true)
            ->assertJsonCount(3, 'data.0.roles.0.permissions')
            ->assertJsonMissingPath('data.0.permissions');

        // Verify User A has HR template permissions ONLY
        Sanctum::actingAs($userA->fresh(), ['*']);
        $this->getJson('/api/v1/users')->assertOk();
        $this->getJson('/api/v1/departments')->assertForbidden();

        // Endpoint 3: Assign custom role (stored in roles table with is_template = false) + seeded permissions to User B
        Sanctum::actingAs($this->superAdmin, ['*']);

        // Rejects non-seeded permission & reserved super_admin role name
        $this->postJson('/api/v1/roles/assign-custom', [
            'user_id' => $userB->id,
            'role' => 'super_admin',
            'permissions' => ['fake.permission'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['role', 'permissions.0']);

        // Rejects modifying own permissions -> 409
        $this->postJson('/api/v1/roles/assign-custom', [
            'user_id' => $this->superAdmin->id,
            'role' => 'محاسب',
            'permissions' => [SystemPermission::DEPARTMENTS_VIEW->value],
        ])->assertConflict();

        // Valid custom assignment for User B
        $customResponse = $this->postJson('/api/v1/roles/assign-custom', [
            'user_id' => $userB->id,
            'role' => 'محاسب فرع المكلا',
            'permissions' => [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::ACTIVITY_LOGS_VIEW->value,
            ],
        ]);

        $customResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.roles.0.name', 'محاسب فرع المكلا')
            ->assertJsonPath('data.roles.0.label', 'محاسب فرع المكلا')
            ->assertJsonPath('data.roles.0.is_template', false)
            ->assertJsonPath('data.roles.0.permissions', [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::ACTIVITY_LOGS_VIEW->value,
            ])
            ->assertJsonMissingPath('data.permissions');

        $customRoleId = $customResponse->json('data.roles.0.id');

        // Custom role IS stored in roles table with is_template = false
        $this->assertSame($rolesCountAfterTemplate + 1, Role::query()->count());
        $this->assertDatabaseHas('roles', [
            'id' => $customRoleId,
            'label' => 'محاسب فرع المكلا',
            'is_template' => false,
        ]);

        // Filtering roles by is_template=true vs is_template=false
        $this->getJson('/api/v1/roles?is_template=true')
            ->assertOk()
            ->assertJsonPath('meta.total', $rolesCountAfterTemplate);

        $this->getJson('/api/v1/roles?is_template=false')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $customRoleId);

        // Cannot assign another user's private custom role via assign-template -> 422
        $this->postJson('/api/v1/roles/assign-template', [
            'user_ids' => [$userA->id],
            'role_ids' => [$customRoleId],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['role_ids.0']);

        // Verify User B's actual API access & /auth/me payload
        Sanctum::actingAs($userB->fresh(), ['*']);
        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.roles.0.label', 'محاسب فرع المكلا')
            ->assertJsonPath('data.roles.0.is_template', false)
            ->assertJsonPath('data.roles.0.permissions', [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::ACTIVITY_LOGS_VIEW->value,
            ])
            ->assertJsonMissingPath('data.permissions');

        $this->getJson('/api/v1/departments')->assertOk();
        $this->getJson('/api/v1/activity-logs')->assertOk();
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->postJson('/api/v1/departments', ['name' => 'ممنوع'])->assertForbidden();

        // Switching User B later to HR template cleans up old unused private custom role
        Sanctum::actingAs($this->superAdmin, ['*']);
        $this->postJson('/api/v1/roles/assign-template', [
            'user_ids' => [$userB->id],
            'role_ids' => [$hrRoleId],
        ])->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.roles.0.name', 'HR')
            ->assertJsonPath('data.0.roles.0.is_template', true);

        $this->assertDatabaseMissing('roles', ['id' => $customRoleId]);

        Sanctum::actingAs($userB->fresh(), ['*']);
        $this->getJson('/api/v1/users')->assertOk();
        $this->getJson('/api/v1/departments')->assertForbidden();

        // Assign multiple templates to multiple users at once via user_ids + role_ids
        Sanctum::actingAs($this->superAdmin, ['*']);
        $deptViewerRoleId = $this->postJson('/api/v1/roles/create-template', [
            'name' => 'Departments Viewer',
            'permissions' => [SystemPermission::DEPARTMENTS_VIEW->value],
        ])->assertCreated()->json('data.id');

        // Reject missing user_ids / role_ids
        $this->postJson('/api/v1/roles/assign-template', [
            'user_id' => $userB->id,
            'role_id' => $hrRoleId,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['user_ids', 'role_ids']);

        // Reject batch containing current actor's own ID -> 409 without modifying other users
        $this->postJson('/api/v1/roles/assign-template', [
            'user_ids' => [$userA->id, $this->superAdmin->id],
            'role_ids' => [$deptViewerRoleId],
        ])->assertConflict();

        $this->assertSame(['HR'], $userA->fresh()->roles->pluck('name')->all());

        // Assign both templates to both User A and User B in one request (each role holds its own permissions)
        $this->postJson('/api/v1/roles/assign-template', [
            'user_ids' => [$userA->id, $userB->id],
            'role_ids' => [$hrRoleId, $deptViewerRoleId],
        ])->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $userA->id)
            ->assertJsonCount(2, 'data.0.roles')
            ->assertJsonCount(3, 'data.0.roles.0.permissions')
            ->assertJsonPath('data.0.roles.1.permissions', [SystemPermission::DEPARTMENTS_VIEW->value])
            ->assertJsonMissingPath('data.0.permissions')
            ->assertJsonPath('data.1.id', $userB->id)
            ->assertJsonCount(2, 'data.1.roles')
            ->assertJsonCount(3, 'data.1.roles.0.permissions')
            ->assertJsonPath('data.1.roles.1.permissions', [SystemPermission::DEPARTMENTS_VIEW->value])
            ->assertJsonMissingPath('data.1.permissions');
    }

    public function test_supports_module_group_shorthands_like_users_wildcard_in_template_and_custom_permissions(): void
    {
        // 1. Create template with full users module via "users.*" + single department permission (form-data string)
        $roleResponse = $this->post('/api/v1/roles/create-template', [
            'name' => 'users_admin',
            'label' => 'مدير المستخدمين',
            'permissions' => 'users.*,departments.view',
        ], ['Accept' => 'application/json']);

        $roleResponse->assertCreated()
            ->assertJsonPath('data.permissions_count', 7);

        $rolePermissionNames = collect($roleResponse->json('data.permissions'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing([
            ...SystemPermission::valuesForGroup('users'),
            SystemPermission::DEPARTMENTS_VIEW->value,
        ], $rolePermissionNames);

        // 2. Assign custom full departments + user_attachments modules via shorthand to a specific user
        $employee = User::withoutEvents(fn () => User::factory()->create(['must_change_password' => false]));

        $customResponse = $this->postJson('/api/v1/roles/assign-custom', [
            'user_id' => $employee->id,
            'role' => 'مشرف الأقسام والمرفقات',
            'permissions' => ['departments.*', 'user-attachments.*'],
        ]);

        $customResponse->assertOk()
            ->assertJsonPath('data.roles.0.label', 'مشرف الأقسام والمرفقات')
            ->assertJsonPath('data.roles.0.is_template', false)
            ->assertJsonCount(10, 'data.roles.0.permissions')
            ->assertJsonMissingPath('data.permissions');

        // 3. Unknown wildcard group is still rejected with 422
        $this->postJson('/api/v1/roles/assign-custom', [
            'user_id' => $employee->id,
            'role' => 'اختبار',
            'permissions' => ['unknown_module.*'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions.0']);
    }

    public function test_can_fetch_role_templates_stats_sorted_by_users_count(): void
    {
        $hrRoleId = $this->postJson('/api/v1/roles/create-template', [
            'name' => 'HR',
            'label' => 'الموارد البشرية',
            'permissions' => ['users.view', 'users.create'],
        ])->assertCreated()->json('data.id');

        $emptyTemplateId = $this->postJson('/api/v1/roles/create-template', [
            'name' => 'Auditor',
            'label' => 'مدقق',
            'permissions' => ['activity-logs.view'],
        ])->assertCreated()->json('data.id');

        $u1 = User::withoutEvents(fn () => User::factory()->create(['must_change_password' => false]));
        $u2 = User::withoutEvents(fn () => User::factory()->create(['must_change_password' => false]));
        $u3 = User::withoutEvents(fn () => User::factory()->create(['must_change_password' => false]));

        // Assign HR template to 2 users in one form-data request via comma-separated user_ids & role_ids
        $this->post('/api/v1/roles/assign-template', [
            'user_ids' => "{$u1->id},{$u2->id}",
            'role_ids' => (string) $hrRoleId,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonCount(2, 'data');

        // Assign custom role to 1 user (listed under custom_roles with same detail shape as templates)
        $customRoleId = $this->postJson('/api/v1/roles/assign-custom', [
            'user_id' => $u3->id,
            'role' => 'دور خاص',
            'permissions' => ['departments.view'],
        ])->assertOk()->json('data.roles.0.id');

        $response = $this->getJson('/api/v1/roles/stats');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم جلب إحصائيات القوالب بنجاح.')
            ->assertJsonPath('data.roles_count', 4) // super_admin + HR + Auditor + custom role
            ->assertJsonPath('data.templates_count', 3) // super_admin + HR + Auditor
            ->assertJsonPath('data.custom_roles_count', 1)
            ->assertJsonCount(4, 'data.roles')
            ->assertJsonPath('data.roles.0', [
                'id' => $hrRoleId,
                'name' => 'HR',
                'label' => 'الموارد البشرية',
                'is_template' => true,
                'users_count' => 2,
            ])
            ->assertJsonPath('data.roles.1.name', 'super_admin')
            ->assertJsonPath('data.roles.1.is_template', true)
            ->assertJsonPath('data.roles.1.users_count', 1)
            ->assertJsonPath('data.roles.2', [
                'id' => $customRoleId,
                'name' => 'دور خاص',
                'label' => 'دور خاص',
                'is_template' => false,
                'users_count' => 1,
            ])
            ->assertJsonPath('data.roles.3', [
                'id' => $emptyTemplateId,
                'name' => 'Auditor',
                'label' => 'مدقق',
                'is_template' => true,
                'users_count' => 0,
            ])
            ->assertJsonCount(3, 'data.templates')
            ->assertJsonPath('data.templates.0', [
                'id' => $hrRoleId,
                'name' => 'HR',
                'label' => 'الموارد البشرية',
                'is_system' => false,
                'users_count' => 2,
                'permissions_count' => 2,
            ])
            ->assertJsonPath('data.templates.1.name', 'super_admin')
            ->assertJsonPath('data.templates.1.users_count', 1)
            ->assertJsonPath('data.templates.2', [
                'id' => $emptyTemplateId,
                'name' => 'Auditor',
                'label' => 'مدقق',
                'is_system' => false,
                'users_count' => 0,
                'permissions_count' => 1,
            ])
            ->assertJsonCount(1, 'data.custom_roles')
            ->assertJsonPath('data.custom_roles.0', [
                'id' => $customRoleId,
                'name' => 'دور خاص',
                'label' => 'دور خاص',
                'is_system' => false,
                'users_count' => 1,
                'permissions_count' => 1,
            ]);
    }
}
