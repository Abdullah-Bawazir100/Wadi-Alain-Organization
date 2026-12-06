<?php

namespace Tests\Feature\Departments;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class DepartmentApiTest extends TestCase
{
    use RefreshDatabase;

    private User $authUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->authUser = $this->actingAsSuperAdmin();
    }

    public function test_can_list_active_departments_with_pagination(): void
    {
        Department::factory()->count(3)->active()->create();
        Department::factory()->count(2)->inactive()->create();

        $response = $this->getJson('/api/v1/departments?per_page=2');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2);

        $this->assertTrue($response->json('data.0.is_active'));
    }

    public function test_can_filter_departments_by_status_and_search(): void
    {
        Department::factory()->active()->create(['name' => 'قسم التقنية', 'description' => 'تطوير الأنظمة']);
        Department::factory()->inactive()->create(['name' => 'قسم الأرشيف القديم', 'description' => 'موقف']);
        Department::factory()->active()->create(['name' => 'قسم الموارد البشرية', 'description' => 'شؤون الموظفين']);

        $inactiveResponse = $this->getJson('/api/v1/departments?status=inactive');
        $inactiveResponse->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'قسم الأرشيف القديم')
            ->assertJsonPath('data.0.is_active', false);

        $allResponse = $this->getJson('/api/v1/departments?status=all');
        $allResponse->assertOk()
            ->assertJsonPath('meta.total', 3);

        $searchResponse = $this->getJson('/api/v1/departments?status=all&search=التقنية');
        $searchResponse->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'قسم التقنية');
    }

    public function test_can_create_department_and_logs_activity(): void
    {
        $response = $this->postJson('/api/v1/departments', [
            'name' => 'قسم المالية',
            'description' => 'إدارة الحسابات والميزانية',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'قسم المالية')
            ->assertJsonPath('data.description', 'إدارة الحسابات والميزانية')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('departments', [
            'name' => 'قسم المالية',
            'is_active' => true,
        ]);

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'departments')
                ->where('event', 'created')
                ->exists()
        );

        // Creating a department explicitly marked inactive (is_active: false)
        $inactiveCreate = $this->postJson('/api/v1/departments', [
            'name' => 'قسم مؤرشف',
            'is_active' => false,
        ]);

        $inactiveCreate->assertCreated()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('departments', [
            'name' => 'قسم مؤرشف',
            'is_active' => false,
        ]);
    }

    public function test_cannot_create_department_with_duplicate_name(): void
    {
        Department::factory()->create(['name' => 'قسم الهندسة']);

        $response = $this->postJson('/api/v1/departments', [
            'name' => 'قسم الهندسة',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_can_show_department_and_returns_404_when_not_found_or_non_numeric(): void
    {
        $department = Department::factory()->create(['name' => 'قسم المشاريع']);

        $this->getJson("/api/v1/departments/{$department->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $department->id)
            ->assertJsonPath('data.name', 'قسم المشاريع')
            ->assertJsonPath('data.is_active', true);

        $this->getJson('/api/v1/departments/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'القسم غير موجود.');

        $this->getJson('/api/v1/departments/invalid-id')
            ->assertNotFound();
    }

    public function test_can_update_department_keeping_same_name_and_clearing_description(): void
    {
        $department = Department::factory()->create([
            'name' => 'قسم الجودة',
            'description' => 'وصف أولي',
            'is_active' => true,
        ]);

        $response = $this->putJson("/api/v1/departments/{$department->id}", [
            'name' => 'قسم الجودة',
            'description' => null,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'قسم الجودة')
            ->assertJsonPath('data.description', null);

        $this->assertDatabaseHas('departments', [
            'id' => $department->id,
            'name' => 'قسم الجودة',
            'description' => null,
        ]);
    }

    public function test_cannot_update_department_to_another_departments_name(): void
    {
        Department::factory()->create(['name' => 'القسم الأول']);
        $second = Department::factory()->create(['name' => 'القسم الثاني']);

        $this->putJson("/api/v1/departments/{$second->id}", [
            'name' => 'القسم الأول',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_can_deactivate_and_reactivate_department_with_conflict_guards(): void
    {
        $department = Department::factory()->active()->create();

        // Deactivate via DELETE
        $this->deleteJson("/api/v1/departments/{$department->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_active', false);

        // Deactivating again returns 409 Conflict
        $this->patchJson("/api/v1/departments/{$department->id}/deactivate")
            ->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'القسم موقف بالفعل.');

        // Activate via PATCH
        $this->patchJson("/api/v1/departments/{$department->id}/activate")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_active', true);

        // Activating again returns 409 Conflict
        $this->patchJson("/api/v1/departments/{$department->id}/activate")
            ->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'القسم نشط بالفعل.');
    }

    public function test_can_list_inactive_departments_via_dedicated_route(): void
    {
        Department::factory()->count(2)->active()->create();
        Department::factory()->inactive()->create(['name' => 'قسم موقوف 1']);
        Department::factory()->inactive()->create(['name' => 'قسم موقوف 2']);

        $response = $this->getJson('/api/v1/departments/inactive?per_page=10');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.is_active', false)
            ->assertJsonPath('data.1.is_active', false);

        $this->getJson('/api/v1/departments/inactive?search=موقوف 1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'قسم موقوف 1');
    }

    public function test_can_fetch_department_stats(): void
    {
        Department::factory()->count(4)->active()->create();
        Department::factory()->count(2)->inactive()->create();

        $this->getJson('/api/v1/departments/stats')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', [
                'departments_count' => 6,
                'active_departments_count' => 4,
                'inactive_departments_count' => 2,
            ]);
    }

    public function test_department_validation_and_not_found_edge_cases(): void
    {
        // Missing name -> 422
        $this->postJson('/api/v1/departments', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        // Invalid filter params -> 422
        $this->getJson('/api/v1/departments?status=unknown&per_page=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'per_page']);

        // Update / deactivate / activate non-existent -> 404
        $this->putJson('/api/v1/departments/999999', ['name' => 'غير موجود'])
            ->assertNotFound()
            ->assertJsonPath('success', false);

        $this->patchJson('/api/v1/departments/999999/deactivate')
            ->assertNotFound()
            ->assertJsonPath('success', false);

        $this->patchJson('/api/v1/departments/999999/activate')
            ->assertNotFound()
            ->assertJsonPath('success', false);

        // Stats on empty table -> zeros
        $this->getJson('/api/v1/departments/stats')
            ->assertOk()
            ->assertJsonPath('data', [
                'departments_count' => 0,
                'active_departments_count' => 0,
                'inactive_departments_count' => 0,
            ]);
    }

    public function test_department_routes_require_authentication_and_changed_password(): void
    {
        // Unauthenticated -> 401
        auth()->forgetGuards();
        $this->getJson('/api/v1/departments')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'غير مصرح بالدخول. يرجى تسجيل الدخول أولاً.');

        // User with default password not changed yet -> 403
        $pendingUser = User::withoutEvents(
            fn () => User::factory()->create(['must_change_password' => true])
        );
        Sanctum::actingAs($pendingUser, ['auth:change-password']);

        $this->getJson('/api/v1/departments')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'PASSWORD_CHANGE_REQUIRED');

        // Authenticated user records causer_id in activity_log
        Sanctum::actingAs($this->authUser, ['*']);
        $this->postJson('/api/v1/departments', ['name' => 'قسم الأمن السيبراني'])
            ->assertCreated();

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'departments')
                ->where('event', 'created')
                ->where('causer_id', $this->authUser->id)
                ->exists()
        );
    }

    public function test_can_fetch_departments_users_stats_sorted_by_users_count(): void
    {
        $tech = Department::factory()->active()->create(['name' => 'قسم التقنية']);
        $hr = Department::factory()->inactive()->create(['name' => 'قسم الموارد البشرية']);
        $empty = Department::factory()->active()->create(['name' => 'قسم التخطيط']);

        User::withoutEvents(function () use ($tech, $hr): void {
            User::factory()->count(3)->forDepartment($tech)->create();
            User::factory()->count(1)->forDepartment($hr)->create();
        });

        $response = $this->getJson('/api/v1/departments/stats/users');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم جلب إحصائيات المستخدمين في الأقسام بنجاح.')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('data.0', [
                'id' => $tech->id,
                'name' => 'قسم التقنية',
                'users_count' => 3,
                'is_active' => true,
            ])
            ->assertJsonPath('data.1', [
                'id' => $hr->id,
                'name' => 'قسم الموارد البشرية',
                'users_count' => 1,
                'is_active' => false,
            ])
            ->assertJsonPath('data.2', [
                'id' => $empty->id,
                'name' => 'قسم التخطيط',
                'users_count' => 0,
                'is_active' => true,
            ]);

        // Supports per_page & page pagination
        $this->getJson('/api/v1/departments/stats/users?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_deactivating_department_with_active_users_warns_first_then_deactivates_them_in_that_department_only(): void
    {
        $salesDept = Department::factory()->active()->create(['name' => 'قسم المبيعات']);
        $techDept = Department::factory()->active()->create(['name' => 'قسم التقنية']);

        // Employee One works in BOTH Sales and Tech; Employee Two works only in Sales
        $employeeOne = User::factory()
            ->active()
            ->forDepartment($salesDept, isActiveInDepartment: true)
            ->forDepartment($techDept, isActiveInDepartment: true)
            ->create(['must_change_password' => false]);
        $employeeTwo = User::factory()
            ->active()
            ->forDepartment($salesDept, isActiveInDepartment: true)
            ->create(['must_change_password' => false]);

        $employeeToken = $employeeOne->createToken('mobile', ['*'])->plainTextToken;

        // 1. First attempt without confirm=true -> 409 warning, nothing deactivated
        $this->deleteJson("/api/v1/departments/{$salesDept->id}")
            ->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.code', 'DEPARTMENT_HAS_ACTIVE_USERS')
            ->assertJsonPath('errors.requires_confirmation', true)
            ->assertJsonPath('errors.active_users_count', 2);

        $this->assertTrue($salesDept->fresh()->is_active);
        $this->assertDatabaseHas('departments_users', [
            'department_id' => $salesDept->id,
            'user_id' => $employeeOne->id,
            'is_active' => true,
        ]);

        // 2. Second attempt with confirm=true -> deactivates department + sets pivot is_active=false ONLY in Sales
        $this->deleteJson("/api/v1/departments/{$salesDept->id}?confirm=true")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم إيقاف القسم وإيقاف 2 موظف تابع له بنجاح.')
            ->assertJsonPath('data.is_active', false);

        $this->assertFalse($salesDept->fresh()->is_active);

        // Both employees are now inactive inside Sales department
        $this->assertDatabaseHas('departments_users', [
            'department_id' => $salesDept->id,
            'user_id' => $employeeOne->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('departments_users', [
            'department_id' => $salesDept->id,
            'user_id' => $employeeTwo->id,
            'is_active' => false,
        ]);

        // Employee One REMAINS active in Tech department AND global user account + token remain active!
        $this->assertDatabaseHas('departments_users', [
            'department_id' => $techDept->id,
            'user_id' => $employeeOne->id,
            'is_active' => true,
        ]);
        $this->assertTrue($employeeOne->fresh()->is_active);
        $this->assertTrue($employeeTwo->fresh()->is_active);

        auth()->forgetGuards();
        $this->withToken($employeeToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        // 3. Regular user with departments.deactivate still cannot deactivate a department they work in
        $ownDepartment = Department::factory()->active()->create(['name' => 'قسم الإدارة']);
        $regularAdmin = User::withoutEvents(
            fn () => User::factory()->active()->forDepartment($ownDepartment, isActiveInDepartment: true)->create(['must_change_password' => false])
        );
        $regularAdmin->givePermissionTo('departments.deactivate');
        Sanctum::actingAs($regularAdmin->fresh(), ['*']);

        $this->deleteJson("/api/v1/departments/{$ownDepartment->id}?confirm=true")
            ->assertConflict()
            ->assertJsonPath('message', 'لا يمكنك إيقاف قسم تعمل فيه.');

        // 4. Super Admin CAN bypass the own-department guard and deactivate it with confirmation
        $this->authUser->departments()->attach($ownDepartment->id, ['is_active' => true]);
        Sanctum::actingAs($this->authUser->fresh(), ['*']);

        $this->deleteJson("/api/v1/departments/{$ownDepartment->id}?confirm=true")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // 5. Super Admin remains unrestricted even after deactivating their own department
        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->getJson("/api/v1/departments/{$ownDepartment->id}")->assertOk();
    }

    public function test_deactivated_department_blocks_single_department_employee_completely_and_blocks_multi_department_employee_from_deactivated_department_only(): void
    {
        $salesDept = Department::factory()->active()->create(['name' => 'قسم المبيعات']);
        $techDept = Department::factory()->active()->create(['name' => 'قسم التقنية']);

        // Employee One: works in BOTH Sales and Tech
        $employeeOne = User::withoutEvents(
            fn () => User::factory()
                ->active()
                ->forDepartment($salesDept, isActiveInDepartment: true)
                ->forDepartment($techDept, isActiveInDepartment: true)
                ->create([
                    'phone' => '775111001',
                    'user_name' => '775111001',
                    'password' => 'StrongPass99',
                    'must_change_password' => false,
                ])
        );
        $employeeOne->givePermissionTo([
            'departments.view',
            'departments.update',
            'departments.activate',
            'users.view',
        ]);

        // Employee Two: works ONLY in Sales
        $employeeTwo = User::withoutEvents(
            fn () => User::factory()
                ->active()
                ->forDepartment($salesDept, isActiveInDepartment: true)
                ->create([
                    'phone' => '775111002',
                    'user_name' => '775111002',
                    'password' => 'StrongPass99',
                    'must_change_password' => false,
                ])
        );
        $employeeTwo->givePermissionTo([
            'departments.view',
            'users.view',
            'activity-logs.view',
            'roles.view',
        ]);

        $employeeOneToken = $employeeOne->createToken('web', ['*'])->plainTextToken;
        $employeeTwoToken = $employeeTwo->createToken('web', ['*'])->plainTextToken;

        // Deactivate Sales department along with its active employees
        $this->patchJson("/api/v1/departments/{$salesDept->id}/deactivate?confirm=true")
            ->assertOk()
            ->assertJsonPath('message', 'تم إيقاف القسم وإيقاف 2 موظف تابع له بنجاح.');

        // --- A. Employee Two (ONLY in Sales) is blocked from seeing anything in the system ---
        auth()->forgetGuards();

        $expectedSingleDeptMessage = 'القسم الذي تعمل فيه (قسم المبيعات) موقف حالياً، لا يمكنك الوصول إلى النظام يرجى التواصل مع الإدارة.';

        $this->withToken($employeeTwoToken)
            ->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', $expectedSingleDeptMessage)
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED')
            ->assertJsonPath('errors.departments.0', [
                'id' => $salesDept->id,
                'name' => 'قسم المبيعات',
            ]);

        $this->withToken($employeeTwoToken)->getJson('/api/v1/departments')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED');

        $this->withToken($employeeTwoToken)->getJson('/api/v1/users')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED');

        $this->withToken($employeeTwoToken)->getJson('/api/v1/activity-logs')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED');

        $this->withToken($employeeTwoToken)->getJson('/api/v1/roles')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED');

        // Also blocked from logging in while their department is deactivated
        $this->postJson('/api/v1/auth/login', [
            'user_name' => '775111002',
            'password' => 'StrongPass99',
        ])->assertForbidden()
            ->assertJsonPath('message', $expectedSingleDeptMessage)
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED');

        // Still allowed to logout cleanly
        $this->withToken($employeeTwoToken)->postJson('/api/v1/auth/logout')->assertOk();

        // --- B. Employee One (Sales + Tech) continues working normally, EXCEPT cannot access deactivated Sales ---
        auth()->forgetGuards();

        $this->withToken($employeeOneToken)->getJson('/api/v1/auth/me')->assertOk();
        $this->withToken($employeeOneToken)->getJson('/api/v1/departments')->assertOk();
        $this->withToken($employeeOneToken)->getJson("/api/v1/departments/{$techDept->id}")->assertOk();
        $this->withToken($employeeOneToken)->getJson("/api/v1/users?department_id={$techDept->id}")->assertOk();

        $expectedSpecificDeptMessage = 'القسم الذي تعمل فيه (قسم المبيعات) موقف حالياً، لا يمكنك الوصول إليه يرجى التواصل مع الإدارة.';

        $this->withToken($employeeOneToken)
            ->getJson("/api/v1/departments/{$salesDept->id}")
            ->assertForbidden()
            ->assertJsonPath('message', $expectedSpecificDeptMessage)
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED');

        $this->withToken($employeeOneToken)
            ->getJson("/api/v1/users?department_id={$salesDept->id}")
            ->assertForbidden()
            ->assertJsonPath('message', $expectedSpecificDeptMessage)
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED');

        $this->withToken($employeeOneToken)
            ->patchJson("/api/v1/departments/{$salesDept->id}", ['description' => 'محاولة تعديل'])
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED');

        $this->withToken($employeeOneToken)
            ->patchJson("/api/v1/departments/{$salesDept->id}/activate?activate_users=true")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED');

        // --- C. If Tech is ALSO deactivated, Employee One is now blocked from the entire system ---
        Sanctum::actingAs($this->authUser->fresh(), ['*']);
        $this->patchJson("/api/v1/departments/{$techDept->id}/deactivate?confirm=true")->assertOk();

        auth()->forgetGuards();
        $this->withToken($employeeOneToken)
            ->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('message', 'جميع الأقسام التي تعمل فيها موقفة حالياً، لا يمكنك الوصول إلى النظام يرجى التواصل مع الإدارة.')
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED')
            ->assertJsonCount(2, 'errors.departments');

        // --- D. Reactivating Sales WITH activate_users=true restores access for both employees immediately ---
        Sanctum::actingAs($this->authUser->fresh(), ['*']);
        $this->patchJson("/api/v1/departments/{$salesDept->id}/activate?activate_users=true")->assertOk();

        auth()->forgetGuards();
        $this->withToken($employeeOneToken)->getJson('/api/v1/auth/me')->assertOk();
        $this->withToken($employeeOneToken)->getJson("/api/v1/departments/{$salesDept->id}")->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'user_name' => '775111002',
            'password' => 'StrongPass99',
        ])->assertOk();
    }

    public function test_can_fetch_all_departments_with_their_associated_users(): void
    {
        $tech = Department::factory()->active()->create([
            'name' => 'قسم التقنية',
            'description' => 'تطوير الأنظمة',
        ]);
        $hr = Department::factory()->inactive()->create([
            'name' => 'قسم الموارد البشرية',
            'description' => 'شؤون الموظفين',
        ]);
        $empty = Department::factory()->active()->create([
            'name' => 'قسم التخطيط',
        ]);

        [$techUserOne, $techUserTwo, $hrUser] = User::withoutEvents(function () use ($tech, $hr): array {
            $u1 = User::factory()->active()->forDepartment($tech, isActiveInDepartment: true)->create(['name' => 'أحمد التقني']);
            $u2 = User::factory()->active()->forDepartment($tech, isActiveInDepartment: false)->create(['name' => 'سالم المبرمج']);
            $u3 = User::factory()->active()->forDepartment($hr, isActiveInDepartment: false)->create(['name' => 'خالد الموارد']);
            User::factory()->active()->create(['name' => 'مستخدم بدون قسم']);

            return [$u1, $u2, $u3];
        });

        $response = $this->getJson('/api/v1/departments/with-users');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم جلب الأقسام مع المستخدمين المرتبطين بها بنجاح.')
            ->assertJsonCount(3, 'data');

        $departmentsById = collect($response->json('data'))->keyBy('id');

        $this->assertSame('قسم التقنية', $departmentsById[$tech->id]['name']);
        $this->assertTrue($departmentsById[$tech->id]['is_active']);
        $this->assertSame(2, $departmentsById[$tech->id]['users_count']);
        $this->assertSame(
            [$techUserTwo->id, $techUserOne->id],
            collect($departmentsById[$tech->id]['users'])->pluck('id')->all()
        );
        $this->assertSame('سالم المبرمج', $departmentsById[$tech->id]['users'][0]['name']);
        $this->assertFalse($departmentsById[$tech->id]['users'][0]['is_active']);
        $this->assertTrue($departmentsById[$tech->id]['users'][1]['is_active']);
        $this->assertArrayNotHasKey('is_active_in_department', $departmentsById[$tech->id]['users'][0]);
        $this->assertArrayNotHasKey('departments', $departmentsById[$tech->id]['users'][0]);

        $this->assertSame('قسم الموارد البشرية', $departmentsById[$hr->id]['name']);
        $this->assertFalse($departmentsById[$hr->id]['is_active']);
        $this->assertSame(1, $departmentsById[$hr->id]['users_count']);
        $this->assertSame([$hrUser->id], collect($departmentsById[$hr->id]['users'])->pluck('id')->all());
        $this->assertFalse($departmentsById[$hr->id]['users'][0]['is_active']);

        $this->assertSame('قسم التخطيط', $departmentsById[$empty->id]['name']);
        $this->assertSame(0, $departmentsById[$empty->id]['users_count']);
        $this->assertSame([], $departmentsById[$empty->id]['users']);

        // Supports per_page & page pagination
        $this->getJson('/api/v1/departments/with-users?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_can_activate_department_only_or_with_associated_users(): void
    {
        // Option 1: Activate department ONLY without linked employees (activate_users = false)
        $deptOnly = Department::factory()->inactive()->create(['name' => 'قسم العمليات']);
        $empOnlyOne = User::factory()->active()->forDepartment($deptOnly, isActiveInDepartment: false)->create();
        $empOnlyTwo = User::factory()->active()->forDepartment($deptOnly, isActiveInDepartment: false)->create();

        $this->patchJson("/api/v1/departments/{$deptOnly->id}/activate", [
            'activate_users' => false,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم تفعيل القسم بنجاح.')
            ->assertJsonPath('data.is_active', true);

        $this->assertTrue($deptOnly->fresh()->is_active);
        $this->assertDatabaseHas('departments_users', [
            'department_id' => $deptOnly->id,
            'user_id' => $empOnlyOne->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('departments_users', [
            'department_id' => $deptOnly->id,
            'user_id' => $empOnlyTwo->id,
            'is_active' => false,
        ]);

        // Option 2: Activate department WITH its linked employees (activate_users = true)
        $deptWithUsers = Department::factory()->inactive()->create(['name' => 'قسم الدعم الفني']);
        $empWithOne = User::factory()->active()->forDepartment($deptWithUsers, isActiveInDepartment: false)->create();
        $empWithTwo = User::factory()->active()->forDepartment($deptWithUsers, isActiveInDepartment: false)->create();

        $this->patchJson("/api/v1/departments/{$deptWithUsers->id}/activate", [
            'activate_users' => true,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم تفعيل القسم وتفعيل 2 موظف تابع له بنجاح.')
            ->assertJsonPath('data.is_active', true);

        $this->assertTrue($deptWithUsers->fresh()->is_active);
        $this->assertDatabaseHas('departments_users', [
            'department_id' => $deptWithUsers->id,
            'user_id' => $empWithOne->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('departments_users', [
            'department_id' => $deptWithUsers->id,
            'user_id' => $empWithTwo->id,
            'is_active' => true,
        ]);

        // Empty department with activate_users = true activates department normally
        $emptyInactiveDept = Department::factory()->inactive()->create(['name' => 'قسم فارغ']);
        $this->patchJson("/api/v1/departments/{$emptyInactiveDept->id}/activate?activate_users=true")
            ->assertOk()
            ->assertJsonPath('message', 'تم تفعيل القسم بنجاح.')
            ->assertJsonPath('data.is_active', true);

        // Invalid boolean value -> 422
        $anotherInactive = Department::factory()->inactive()->create(['name' => 'قسم آخر']);
        $this->patchJson("/api/v1/departments/{$anotherInactive->id}/activate", [
            'activate_users' => 'invalid',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['activate_users']);
    }
}
