<?php

namespace Tests\Feature\Identity;

use App\Models\Department;
use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\ValueObjects\DepartmentScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DepartmentScopingApiTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->actingAsSuperAdmin();
    }

    public function test_non_super_admin_without_any_department_sees_nothing_with_clarifying_message_across_all_read_endpoints(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('users/images/target.png', 'fake-image');

        $activeDept = Department::factory()->active()->create(['name' => 'قسم التقنية']);
        Department::factory()->inactive()->create(['name' => 'قسم الأرشيف']);

        $otherUser = User::withoutEvents(
            fn () => User::factory()->active()->forDepartment($activeDept)->create([
                'must_change_password' => false,
                'image' => 'users/images/target.png',
            ])
        );

        // User with ALL view/stats permissions, but NOT assigned to any department yet
        $noDeptUser = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );
        $noDeptUser->givePermissionTo([
            SystemPermission::DEPARTMENTS_VIEW->value,
            SystemPermission::DEPARTMENTS_VIEW_STATS->value,
            SystemPermission::USERS_VIEW->value,
            SystemPermission::USERS_VIEW_STATS->value,
        ]);

        Sanctum::actingAs($noDeptUser->fresh(), ['*']);

        // Departments read endpoints -> empty + clarifying message
        $this->getJson('/api/v1/departments')
            ->assertOk()
            ->assertJsonPath('message', DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE)
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/departments/inactive')
            ->assertOk()
            ->assertJsonPath('message', DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE)
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/departments/with-users')
            ->assertOk()
            ->assertJsonPath('message', DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE)
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/departments/stats')
            ->assertOk()
            ->assertJsonPath('message', DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE)
            ->assertJsonPath('data', [
                'departments_count' => 0,
                'active_departments_count' => 0,
                'inactive_departments_count' => 0,
            ]);

        $this->getJson('/api/v1/departments/stats/users')
            ->assertOk()
            ->assertJsonPath('message', DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE)
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/v1/departments/{$activeDept->id}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'NO_DEPARTMENT_ASSIGNED')
            ->assertJsonPath('message', 'لا يمكنك عرض هذه البيانات لأن حسابك غير مرتبط بأي قسم حالياً، يرجى التواصل مع الإدارة لإضافتك إلى قسم.');

        // Users read endpoints -> empty + clarifying message
        $this->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('message', DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE)
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/users/active')
            ->assertOk()
            ->assertJsonPath('message', DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE)
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/users/inactive')
            ->assertOk()
            ->assertJsonPath('message', DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE)
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/users/stats')
            ->assertOk()
            ->assertJsonPath('message', DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE)
            ->assertJsonPath('data', [
                'users_count' => 0,
                'active_users_count' => 0,
                'inactive_users_count' => 0,
            ]);

        $this->getJson("/api/v1/users/{$otherUser->id}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'NO_DEPARTMENT_ASSIGNED')
            ->assertJsonPath('message', 'لا يمكنك عرض هذه البيانات لأن حسابك غير مرتبط بأي قسم حالياً، يرجى التواصل مع الإدارة لإضافتك إلى قسم.');

        $this->get("/api/v1/users/{$otherUser->id}/image")
            ->assertForbidden();
    }

    public function test_non_super_admin_only_sees_own_departments_and_same_department_users_while_super_admin_sees_everything(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('users/images/same.png', 'same-img');
        Storage::disk('local')->put('users/images/other.png', 'other-img');

        $deptA = Department::factory()->active()->create(['name' => 'قسم أ']);
        $deptB = Department::factory()->inactive()->create(['name' => 'قسم ب الموقوف']);
        $deptC = Department::factory()->active()->create(['name' => 'قسم ج الخارجي']);
        $deptD = Department::factory()->inactive()->create(['name' => 'قسم د الموقوف الخارجي']);

        // Scoped user belongs to deptA (active) and deptB (inactive)
        $scopedManager = User::withoutEvents(
            fn () => User::factory()->active()->create(['name' => 'مدير القسم', 'must_change_password' => false])
        );
        $scopedManager->departments()->attach([
            $deptA->id => ['is_active' => true],
            $deptB->id => ['is_active' => false],
        ]);
        $scopedManager->givePermissionTo([
            SystemPermission::DEPARTMENTS_VIEW->value,
            SystemPermission::DEPARTMENTS_VIEW_STATS->value,
            SystemPermission::USERS_VIEW->value,
            SystemPermission::USERS_VIEW_STATS->value,
        ]);

        // Same-department active colleague (also in deptC to test cross-dept filter probing)
        $sameDeptActive = User::withoutEvents(
            fn () => User::factory()->active()->create([
                'name' => 'زميل نشط',
                'must_change_password' => false,
                'image' => 'users/images/same.png',
            ])
        );
        $sameDeptActive->departments()->attach([
            $deptA->id => ['is_active' => true],
            $deptC->id => ['is_active' => true],
        ]);

        // Same-department inactive colleague (in deptB)
        $sameDeptInactive = User::withoutEvents(
            fn () => User::factory()->inactive()->forDepartment($deptB, isActiveInDepartment: false)->create([
                'name' => 'زميل موقف',
                'must_change_password' => false,
            ])
        );

        // External-department user (ONLY in deptC)
        $externalUser = User::withoutEvents(
            fn () => User::factory()->active()->forDepartment($deptC)->create([
                'name' => 'موظف خارجي',
                'must_change_password' => false,
                'image' => 'users/images/other.png',
            ])
        );

        // User with NO department at all
        $unassignedUser = User::withoutEvents(
            fn () => User::factory()->active()->create([
                'name' => 'موظف بلا قسم',
                'must_change_password' => false,
            ])
        );

        // --- 1. Verify scoped manager ONLY sees deptA & deptB and users belonging to them ---
        Sanctum::actingAs($scopedManager->fresh(), ['*']);

        $this->getJson('/api/v1/departments')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $deptA->id);

        $this->getJson('/api/v1/departments/inactive')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $deptB->id);

        $withUsersIds = collect($this->getJson('/api/v1/departments/with-users')->assertOk()->json('data'))
            ->pluck('id')
            ->all();
        $this->assertEqualsCanonicalizing([$deptA->id, $deptB->id], $withUsersIds);

        $this->getJson('/api/v1/departments/stats')
            ->assertOk()
            ->assertJsonPath('data', [
                'departments_count' => 2,
                'active_departments_count' => 1,
                'inactive_departments_count' => 1,
            ]);

        $deptStatsUsersIds = collect($this->getJson('/api/v1/departments/stats/users')->assertOk()->json('data'))
            ->pluck('id')
            ->all();
        $this->assertEqualsCanonicalizing([$deptA->id, $deptB->id], $deptStatsUsersIds);

        $this->getJson("/api/v1/departments/{$deptA->id}")->assertOk();
        $this->getJson("/api/v1/departments/{$deptB->id}")->assertOk();
        $this->getJson("/api/v1/departments/{$deptC->id}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_SCOPE_FORBIDDEN');
        $this->getJson("/api/v1/departments/{$deptD->id}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_SCOPE_FORBIDDEN');

        // Users lists: ONLY scopedManager + sameDeptActive + sameDeptInactive (3 users total)
        $visibleUserIds = collect($this->getJson('/api/v1/users')->assertOk()->json('data'))
            ->pluck('id')
            ->all();
        $this->assertEqualsCanonicalizing(
            [$scopedManager->id, $sameDeptActive->id, $sameDeptInactive->id],
            $visibleUserIds
        );

        // Filtering by an allowed department works
        $deptAUserIds = collect($this->getJson("/api/v1/users?department_id={$deptA->id}")->assertOk()->json('data'))
            ->pluck('id')
            ->all();
        $this->assertEqualsCanonicalizing([$scopedManager->id, $sameDeptActive->id], $deptAUserIds);

        // Probing an external department via ?department_id={deptC} returns 0 users (even though sameDeptActive is also in deptC)
        $this->getJson("/api/v1/users?department_id={$deptC->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/users/active')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/users/inactive')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $sameDeptInactive->id);

        $this->getJson('/api/v1/users/stats')
            ->assertOk()
            ->assertJsonPath('data', [
                'users_count' => 3,
                'active_users_count' => 2,
                'inactive_users_count' => 1,
            ]);

        // Show single user: allowed for same-dept, forbidden for external & unassigned
        $this->getJson("/api/v1/users/{$sameDeptActive->id}")->assertOk();
        $this->getJson("/api/v1/users/{$sameDeptInactive->id}")->assertOk();
        $this->getJson("/api/v1/users/{$externalUser->id}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_SCOPE_FORBIDDEN');
        $this->getJson("/api/v1/users/{$unassignedUser->id}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_SCOPE_FORBIDDEN');

        // Image access via Bearer respects department scope
        $this->get("/api/v1/users/{$sameDeptActive->id}/image")->assertOk();
        $this->get("/api/v1/users/{$externalUser->id}/image")->assertForbidden();

        // --- 2. Verify Super Admin (even without ANY department!) sees EVERYTHING ---
        Sanctum::actingAs($this->superAdmin->fresh(), ['*']);

        $this->getJson('/api/v1/departments/stats')
            ->assertOk()
            ->assertJsonPath('data', [
                'departments_count' => 4,
                'active_departments_count' => 2,
                'inactive_departments_count' => 2,
            ]);

        $this->getJson('/api/v1/departments/with-users')
            ->assertOk()
            ->assertJsonCount(4, 'data');

        $this->getJson("/api/v1/departments/{$deptC->id}")->assertOk();
        $this->getJson("/api/v1/users/{$externalUser->id}")->assertOk();
        $this->getJson("/api/v1/users/{$unassignedUser->id}")->assertOk();
        $this->get("/api/v1/users/{$externalUser->id}/image")->assertOk();

        // Total users: superAdmin + scopedManager + sameDeptActive + sameDeptInactive + externalUser + unassignedUser = 6
        $this->getJson('/api/v1/users/stats')
            ->assertOk()
            ->assertJsonPath('data', [
                'users_count' => 6,
                'active_users_count' => 5,
                'inactive_users_count' => 1,
            ]);
    }
}
