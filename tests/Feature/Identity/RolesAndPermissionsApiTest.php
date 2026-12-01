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
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.group', 'users')
            ->assertJsonPath('data.0.label', 'إدارة المستخدمين')
            ->assertJsonPath('data.1.group', 'user_attachments')
            ->assertJsonPath('data.1.label', 'إدارة مرفقات المستخدمين')
            ->assertJsonPath('data.2.group', 'departments')
            ->assertJsonPath('data.2.label', 'إدارة الأقسام')
            ->assertJsonPath('data.3.group', 'activity_logs')
            ->assertJsonPath('data.3.label', 'سجل النشاط')
            ->assertJsonPath('data.4.group', 'roles')
            ->assertJsonPath('data.4.label', 'إدارة الأدوار والصلاحيات');

        $allPermissionNames = collect($response->json('data'))
            ->flatMap(fn (array $group) => collect($group['permissions'])->pluck('name'))
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing(SystemPermission::values(), $allPermissionNames);
    }

    public function test_can_create_list_show_update_and_delete_custom_role_and_protects_super_admin(): void
    {
        // 1. Rejects non-system permission names
        $this->postJson('/api/v1/roles', [
            'name' => 'invalid_role',
            'permissions' => ['non.existent.permission'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions.0']);

        // 2. Create custom role with valid system permissions
        $createResponse = $this->postJson('/api/v1/roles', [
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

        // 5. Update role & permissions
        $this->putJson("/api/v1/roles/{$roleId}", [
            'label' => 'مشرف الأقسام المحدث',
            'permissions' => [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::DEPARTMENTS_UPDATE->value,
            ],
        ])->assertOk()
            ->assertJsonPath('data.label', 'مشرف الأقسام المحدث')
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
            ->assertJsonPath('data.permissions', [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::DEPARTMENTS_UPDATE->value,
            ]);

        $this->deleteJson("/api/v1/roles/{$roleId}")
            ->assertConflict()
            ->assertJsonPath('errors.code', 'ROLE_HAS_ASSIGNED_USERS')
            ->assertJsonPath('errors.users_count', 1);

        // 8. Cannot modify own roles -> 409
        $this->putJson("/api/v1/users/{$this->superAdmin->id}/roles", [
            'role_ids' => [],
        ])->assertConflict()
            ->assertJsonPath('message', 'لا يمكنك تعديل أدوار حسابك الشخصي.');

        // 9. Detach role from employee, then deleting the role succeeds
        $this->putJson("/api/v1/users/{$employee->id}/roles", [
            'role_ids' => [],
        ])->assertOk()
            ->assertJsonPath('data.roles', [])
            ->assertJsonPath('data.permissions', []);

        $this->deleteJson("/api/v1/roles/{$roleId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('roles', ['id' => $roleId]);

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
        $limitedRoleId = $this->postJson('/api/v1/roles', [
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
            ->assertJsonCount(3, 'data.permissions');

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
            'role_ids' => [$limitedRoleId],
        ])->assertForbidden();

        // Creating user WITHOUT role_ids works because they have users.create
        $this->postJson('/api/v1/users', [
            'name' => 'موظف عادي',
            'phone' => '770123457',
        ])->assertCreated();

        // 4. Super Admin auth/me returns all system permissions
        Sanctum::actingAs($this->superAdmin, ['*']);
        $mePermissions = $this->getJson('/api/v1/auth/me')->assertOk()->json('data.permissions');
        $this->assertEqualsCanonicalizing(SystemPermission::values(), $mePermissions);
    }

    public function test_three_endpoints_create_template_assign_template_and_assign_custom_role_with_seeded_permissions(): void
    {
        // Endpoint 1: Create reusable HR template role
        $hrRoleId = $this->postJson('/api/v1/roles', [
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

        // Endpoint 2: Assign existing HR template to User A using user_id + role_id
        $this->postJson('/api/v1/roles/assign-template', [
            'user_id' => $userA->id,
            'role_id' => $hrRoleId,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.has_custom_permissions', false)
            ->assertJsonPath('data.custom_role', null)
            ->assertJsonPath('data.roles.0.name', 'HR')
            ->assertJsonCount(3, 'data.permissions');

        // Verify User A has HR template permissions ONLY
        Sanctum::actingAs($userA->fresh(), ['*']);
        $this->getJson('/api/v1/users')->assertOk();
        $this->getJson('/api/v1/departments')->assertForbidden();

        // Endpoint 3: Assign free-text job title + custom seeded permissions to User B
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
        $this->postJson('/api/v1/roles/assign-custom', [
            'user_id' => $userB->id,
            'role' => 'محاسب فرع المكلا',
            'permissions' => [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::ACTIVITY_LOGS_VIEW->value,
            ],
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.has_custom_permissions', true)
            ->assertJsonPath('data.custom_role', 'محاسب فرع المكلا')
            ->assertJsonPath('data.roles', [])
            ->assertJsonPath('data.permissions', [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::ACTIVITY_LOGS_VIEW->value,
            ]);

        // Roles templates table was NOT polluted with one-off custom role titles
        $this->assertSame($rolesCountAfterTemplate, Role::query()->count());

        // Verify User B's actual API access & /auth/me payload
        Sanctum::actingAs($userB->fresh(), ['*']);
        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.has_custom_permissions', true)
            ->assertJsonPath('data.custom_role', 'محاسب فرع المكلا')
            ->assertJsonPath('data.permissions', [
                SystemPermission::DEPARTMENTS_VIEW->value,
                SystemPermission::ACTIVITY_LOGS_VIEW->value,
            ]);

        $this->getJson('/api/v1/departments')->assertOk();
        $this->getJson('/api/v1/activity-logs')->assertOk();
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->postJson('/api/v1/departments', ['name' => 'ممنوع'])->assertForbidden();

        // Switching User B later to HR template clears custom_role & old direct permissions cleanly
        Sanctum::actingAs($this->superAdmin, ['*']);
        $this->postJson('/api/v1/roles/assign-template', [
            'user_id' => $userB->id,
            'role_id' => $hrRoleId,
        ])->assertOk()
            ->assertJsonPath('data.has_custom_permissions', false)
            ->assertJsonPath('data.custom_role', null)
            ->assertJsonPath('data.roles.0.name', 'HR');

        Sanctum::actingAs($userB->fresh(), ['*']);
        $this->getJson('/api/v1/users')->assertOk();
        $this->getJson('/api/v1/departments')->assertForbidden();
    }
}
