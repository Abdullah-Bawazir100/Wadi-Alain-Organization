<?php

namespace Tests\Feature\Users;

use App\Models\Department;
use App\Models\User;
use App\Modules\Users\Application\Jobs\SendUserCredentialsEmailJob;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Spatie\ResponseCache\Facades\ResponseCache;
use Tests\TestCase;

class UserApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->actingAsSuperAdmin();
    }

    public function test_can_create_user_with_departments_auto_username_and_default_password(): void
    {
        $tech = Department::factory()->active()->create(['name' => 'قسم التقنية']);
        $hr = Department::factory()->active()->create(['name' => 'قسم الموارد']);

        Queue::fake();

        $response = $this->postJson('/api/v1/users', [
            'name' => 'أحمد محمد',
            'phone' => '771234567',
            'email' => 'ahmed@example.com',
            'department_ids' => [$tech->id, $hr->id],
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم إنشاء المستخدم بنجاح.')
            ->assertJsonPath('data.user.name', 'أحمد محمد')
            ->assertJsonPath('data.user.phone', '771234567')
            ->assertJsonPath('data.user.user_name', '771234567')
            ->assertJsonPath('data.user.email', 'ahmed@example.com')
            ->assertJsonPath('data.user.is_active', true)
            ->assertJsonPath('data.user.must_change_password', true)
            ->assertJsonPath('data.credentials_email_queued', true)
            ->assertJsonCount(2, 'data.user.departments')
            ->assertJsonPath('data.user.departments.0', [
                'id' => $tech->id,
                'name' => 'قسم التقنية',
                'is_active' => true,
                'user_is_active' => true,
            ]);

        $this->assertArrayNotHasKey('password', $response->json('data.user'));
        $this->assertArrayNotHasKey('temporary_password', $response->json('data'));

        $temporaryPassword = '';
        Queue::assertPushed(SendUserCredentialsEmailJob::class, static function (SendUserCredentialsEmailJob $job) use (&$temporaryPassword): bool {
            $temporaryPassword = $job->credentialsMessage->temporaryPassword;

            return true;
        });

        $this->assertIsString($temporaryPassword);
        $this->assertSame(6, strlen($temporaryPassword));
        $this->assertMatchesRegularExpression('/^[a-z0-9]{6}$/', $temporaryPassword);

        $user = User::query()->where('phone', '771234567')->firstOrFail();
        $this->assertSame('771234567', $user->user_name);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check($temporaryPassword, $user->password));

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'users')
                ->where('event', 'created')
                ->where('subject_id', $user->id)
                ->exists()
        );
    }

    public function test_can_create_user_without_department_but_requires_email(): void
    {
        $this->postJson('/api/v1/users', [
            'name' => 'مدير النظام',
            'phone' => '770000001',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $response = $this->postJson('/api/v1/users', [
            'name' => 'مدير النظام',
            'phone' => '770000001',
            'email' => 'manager001@example.com',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.user_name', '770000001')
            ->assertJsonPath('data.user.email', 'manager001@example.com')
            ->assertJsonPath('data.user.departments', [])
            ->assertJsonPath('data.user.is_active', true)
            ->assertJsonPath('data.user.must_change_password', true)
            ->assertJsonPath('data.credentials_email_queued', true);

        $this->assertArrayNotHasKey('temporary_password', $response->json('data'));
    }

    public function test_can_create_and_update_user_with_form_data_string_or_comma_separated_department_ids(): void
    {
        $deptOne = Department::factory()->active()->create(['name' => 'قسم 1']);
        $deptTwo = Department::factory()->active()->create(['name' => 'قسم 2']);

        // 1. JSON-encoded string "[1, 2]" (common when sent via form-data in Apidog/Postman)
        $resOne = $this->post('/api/v1/users', [
            'name' => 'موظف فورم 1',
            'phone' => '770000051',
            'email' => 'form1@example.com',
            'department_ids' => "[{$deptOne->id}, {$deptTwo->id}]",
        ], ['Accept' => 'application/json']);

        $resOne->assertCreated()
            ->assertJsonCount(2, 'data.user.departments');

        // 2. Comma-separated string "1,2"
        $resTwo = $this->post('/api/v1/users', [
            'name' => 'موظف فورم 2',
            'phone' => '770000052',
            'email' => 'form2@example.com',
            'department_ids' => "{$deptOne->id},{$deptTwo->id}",
        ], ['Accept' => 'application/json']);

        $resTwo->assertCreated()
            ->assertJsonCount(2, 'data.user.departments');

        // 3. Single integer in department_ids on update
        $userId = $resTwo->json('data.user.id');
        $this->putJson("/api/v1/users/{$userId}", [
            'department_ids' => $deptOne->id,
        ])->assertOk()
            ->assertJsonCount(1, 'data.departments');
    }

    public function test_can_create_user_as_inactive_or_active_via_is_active_flag(): void
    {
        $inactiveResponse = $this->postJson('/api/v1/users', [
            'name' => 'مستخدم موقف عند الإنشاء',
            'phone' => '770000010',
            'email' => 'inactive010@example.com',
            'is_active' => false,
        ]);

        $inactiveResponse->assertCreated()
            ->assertJsonPath('data.user.is_active', false);

        $this->assertDatabaseHas('users', [
            'phone' => '770000010',
            'is_active' => false,
        ]);

        $activeResponse = $this->postJson('/api/v1/users', [
            'name' => 'مستخدم نشط عند الإنشاء',
            'phone' => '770000011',
            'email' => 'active011@example.com',
            'is_active' => true,
        ]);

        $activeResponse->assertCreated()
            ->assertJsonPath('data.user.is_active', true);

        $this->assertDatabaseHas('users', [
            'phone' => '770000011',
            'is_active' => true,
        ]);

        // Invalid is_active value -> 422
        $this->postJson('/api/v1/users', [
            'name' => 'مستخدم بقيمة غير صالحة',
            'phone' => '770000012',
            'email' => 'invalid012@example.com',
            'is_active' => 'not-a-bool',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['is_active']);
    }

    public function test_cannot_create_user_with_duplicate_phone_or_email_or_inactive_department(): void
    {
        $inactiveDepartment = Department::factory()->inactive()->create();
        User::factory()->create([
            'phone' => '771112223',
            'user_name' => '771112223',
            'email' => 'taken@example.com',
        ]);

        $this->postJson('/api/v1/users', [
            'name' => 'مستخدم مكرر',
            'phone' => '771112223',
            'email' => 'taken@example.com',
            'department_id' => $inactiveDepartment->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['phone', 'email', 'department_id']);

        // Missing required fields
        $this->postJson('/api/v1/users', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'phone', 'email']);
    }

    public function test_users_route_requires_authentication_and_admin_seeder_can_login(): void
    {
        auth()->forgetGuards();

        $this->postJson('/api/v1/users', [
            'name' => 'مستخدم بدون توكن',
            'phone' => '779999999',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'غير مصرح بالدخول. يرجى تسجيل الدخول أولاً.');

        // Seed admin (idempotent) and login with seeded credentials
        $this->seed(AdminUserSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'user_name' => 'admin',
            'password' => 'Admin@12345',
        ])->assertOk()
            ->assertJsonPath('data.must_change_password', false);

        auth()->forgetGuards();
        $this->withToken($loginResponse->json('data.token'))
            ->postJson('/api/v1/users', [
                'name' => 'موظف جديد',
                'phone' => '778888888',
                'email' => 'newemp888@example.com',
            ])->assertCreated();
    }

    public function test_can_list_all_users_with_pagination_department_status_and_search_filters(): void
    {
        $tech = Department::factory()->create(['name' => 'قسم التقنية']);
        $hr = Department::factory()->create(['name' => 'قسم الموارد']);

        User::factory()->active()->forDepartment($tech)->create([
            'name' => 'سالم أحمد',
            'phone' => '771000001',
            'user_name' => '771000001',
            'email' => 'salem@example.com',
        ]);
        User::factory()->inactive()->forDepartment($hr)->create([
            'name' => 'ليلى ناصر',
            'phone' => '771000002',
            'user_name' => '771000002',
            'email' => 'layla@example.com',
        ]);

        // Default returns ALL users (1 authenticated admin from setUp + 2 created = 3)
        $allResponse = $this->getJson('/api/v1/users?per_page=2');
        $allResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2);

        $this->assertArrayNotHasKey('password', $allResponse->json('data.0'));

        // Filter by status=inactive
        $this->getJson('/api/v1/users?status=inactive')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'ليلى ناصر')
            ->assertJsonPath('data.0.departments.0.name', 'قسم الموارد');

        // Filter by department_id
        $this->getJson("/api/v1/users?department_id={$tech->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'سالم أحمد')
            ->assertJsonPath('data.0.departments.0.id', $tech->id);

        // Search by phone or name
        $this->getJson('/api/v1/users?search=771000001')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'سالم أحمد');

        // Invalid filter -> 422
        $this->getJson('/api/v1/users?status=invalid&per_page=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'per_page']);
    }

    public function test_can_filter_users_by_active_or_inactive_department(): void
    {
        $activeDepartment = Department::factory()->active()->create(['name' => 'قسم نشط']);
        $inactiveDepartment = Department::factory()->inactive()->create(['name' => 'قسم موقوف']);

        User::factory()->active()->forDepartment($activeDepartment)->create(['name' => 'موظف القسم النشط']);
        User::factory()->inactive()->forDepartment($inactiveDepartment)->create(['name' => 'موظف القسم الموقوف 1']);
        User::factory()->active()->forDepartment($inactiveDepartment)->create(['name' => 'موظف القسم الموقوف 2']);

        // Filter by active department
        $this->getJson("/api/v1/users?department_id={$activeDepartment->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'موظف القسم النشط')
            ->assertJsonPath('data.0.departments.0.id', $activeDepartment->id);

        // Filter by inactive department -> returns all users in that department regardless of department status
        $inactiveDeptResponse = $this->getJson("/api/v1/users?department_id={$inactiveDepartment->id}");
        $inactiveDeptResponse->assertOk()
            ->assertJsonPath('meta.total', 2);

        $names = collect($inactiveDeptResponse->json('data'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['موظف القسم الموقوف 1', 'موظف القسم الموقوف 2'], $names);

        // department_id=all returns all users (1 admin + 3 created = 4)
        $this->getJson('/api/v1/users?department_id=all')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);

        // Non-existent department_id -> 422
        $this->getJson('/api/v1/users?department_id=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['department_id']);
    }

    public function test_can_show_user_and_returns_404_when_not_found_or_non_numeric(): void
    {
        $department = Department::factory()->create(['name' => 'قسم الحسابات']);
        $user = User::factory()->forDepartment($department)->create([
            'name' => 'عمر خالد',
            'phone' => '772000001',
            'user_name' => '772000001',
        ]);

        $response = $this->getJson("/api/v1/users/{$user->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'عمر خالد')
            ->assertJsonPath('data.departments', [[
                'id' => $department->id,
                'name' => 'قسم الحسابات',
                'is_active' => true,
                'user_is_active' => true,
            ]]);

        $this->assertArrayNotHasKey('password', $response->json('data'));

        $this->getJson('/api/v1/users/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'المستخدم غير موجود.');

        $this->getJson('/api/v1/users/invalid-id')->assertNotFound();
    }

    public function test_can_deactivate_and_activate_user_revoking_tokens_and_preventing_self_deactivation(): void
    {
        $target = User::factory()->active()->create([
            'name' => 'موظف نشط',
            'must_change_password' => false,
        ]);
        $targetToken = $target->createToken('mobile', ['*'])->plainTextToken;

        // Cannot deactivate own account -> 409
        $this->patchJson("/api/v1/users/{$this->admin->id}/deactivate")
            ->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'لا يمكنك إيقاف حسابك الشخصي.');

        // Deactivate target via PATCH -> revokes target's tokens and logs 'deactivated'
        $this->patchJson("/api/v1/users/{$target->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $target->tokens()->count());

        // Target's existing token is immediately rejected (401)
        auth()->forgetGuards();
        $this->withToken($targetToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        // Re-authenticate as admin for remaining assertions
        Sanctum::actingAs($this->admin, ['*']);

        // Deactivating again -> 409 Conflict
        $this->patchJson("/api/v1/users/{$target->id}/deactivate")
            ->assertConflict()
            ->assertJsonPath('message', 'المستخدم موقف بالفعل.');

        // Activate target -> 200 OK
        $this->patchJson("/api/v1/users/{$target->id}/activate")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_active', true);

        // Activating again -> 409 Conflict
        $this->patchJson("/api/v1/users/{$target->id}/activate")
            ->assertConflict()
            ->assertJsonPath('message', 'المستخدم نشط بالفعل.');

        // Activity logs recorded cleanly without noisy 'updated'
        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'users')
                ->where('event', 'deactivated')
                ->where('subject_id', $target->id)
                ->exists()
        );

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'users')
                ->where('event', 'activated')
                ->where('subject_id', $target->id)
                ->exists()
        );

        $this->assertFalse(
            Activity::query()
                ->where('log_name', 'users')
                ->where('event', 'updated')
                ->where('subject_id', $target->id)
                ->exists()
        );
    }

    public function test_can_update_user_syncing_user_name_from_phone_and_clearing_nullable_fields(): void
    {
        $oldDepartment = Department::factory()->active()->create(['name' => 'قسم قديم']);
        $newDepartment = Department::factory()->active()->create(['name' => 'قسم جديد']);

        $user = User::factory()->forDepartment($oldDepartment)->create([
            'name' => 'أحمد قديم',
            'phone' => '773000001',
            'user_name' => '773000001',
            'email' => 'old@example.com',
        ]);

        // 1. Update phone -> user_name automatically updates to match phone, and departments sync
        $response = $this->putJson("/api/v1/users/{$user->id}", [
            'name' => 'أحمد جديد',
            'phone' => '773000099',
            'email' => 'old@example.com', // keeping same email works!
            'department_ids' => [$newDepartment->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم تحديث بيانات المستخدم بنجاح.')
            ->assertJsonPath('data.name', 'أحمد جديد')
            ->assertJsonPath('data.phone', '773000099')
            ->assertJsonPath('data.user_name', '773000099')
            ->assertJsonPath('data.email', 'old@example.com')
            ->assertJsonPath('data.departments', [[
                'id' => $newDepartment->id,
                'name' => 'قسم جديد',
                'is_active' => true,
                'user_is_active' => true,
            ]]);

        // 2. Clear nullable email & detach all departments while keeping same phone
        $this->patchJson("/api/v1/users/{$user->id}", [
            'phone' => '773000099',
            'email' => null,
            'department_ids' => [],
        ])->assertOk()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.departments', []);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => '773000099',
            'user_name' => '773000099',
            'email' => null,
        ]);
        $this->assertDatabaseMissing('departments_users', [
            'user_id' => $user->id,
        ]);

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'users')
                ->where('event', 'updated')
                ->where('subject_id', $user->id)
                ->exists()
        );
    }

    public function test_update_user_rejects_duplicate_phone_or_email_or_inactive_department_and_returns_404_when_missing(): void
    {
        $inactiveDepartment = Department::factory()->inactive()->create();
        User::factory()->create([
            'phone' => '774000001',
            'user_name' => '774000001',
            'email' => 'other@example.com',
        ]);
        $target = User::factory()->create([
            'phone' => '774000002',
            'user_name' => '774000002',
            'email' => 'target@example.com',
        ]);

        $this->putJson("/api/v1/users/{$target->id}", [
            'phone' => '774000001',
            'email' => 'other@example.com',
            'department_id' => $inactiveDepartment->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['phone', 'email', 'department_id']);

        $this->putJson('/api/v1/users/999999', [
            'name' => 'غير موجود',
        ])->assertNotFound()
            ->assertJsonPath('message', 'المستخدم غير موجود.');
    }

    public function test_user_cannot_activate_or_change_own_status_via_activate_or_update(): void
    {
        // Attempting to activate own account -> 409
        $this->patchJson("/api/v1/users/{$this->admin->id}/activate")
            ->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'لا يمكنك تغيير حالة حسابك الشخصي (تفعيل أو إيقاف).');

        // Attempting to pass is_active on own update -> 409
        $this->putJson("/api/v1/users/{$this->admin->id}", [
            'is_active' => false,
        ])->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'لا يمكنك تغيير حالة حسابك الشخصي (تفعيل أو إيقاف).');

        $this->patchJson("/api/v1/users/{$this->admin->id}", [
            'is_active' => true,
        ])->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'لا يمكنك تغيير حالة حسابك الشخصي (تفعيل أو إيقاف).');
    }

    public function test_can_fetch_user_stats(): void
    {
        $extraSuperAdmin = User::factory()->active()->create();
        $extraSuperAdmin->assignRole('super_admin');
        User::factory()->count(2)->active()->create();
        User::factory()->count(2)->inactive()->create();

        // 1 active super_admin from setUp + 1 extra super_admin + 2 active + 2 inactive = 6 total (4 active, 2 inactive, 2 super_admins)
        $this->getJson('/api/v1/users/stats')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم جلب إحصائيات المستخدمين بنجاح.')
            ->assertJsonPath('data', [
                'users_count' => 6,
                'active_users_count' => 4,
                'inactive_users_count' => 2,
                'super_admins_count' => 2,
            ]);
    }

    public function test_can_list_active_and_inactive_users_via_dedicated_routes(): void
    {
        $department = Department::factory()->create(['name' => 'قسم التشغيل']);

        User::factory()->active()->forDepartment($department)->create(['name' => 'مستخدم نشط 1']);
        User::factory()->inactive()->forDepartment($department)->create(['name' => 'مستخدم موقف 1']);
        User::factory()->inactive()->create(['name' => 'مستخدم موقف 2']);

        // Active users: 1 admin from setUp + 1 active created = 2
        $activeResponse = $this->getJson('/api/v1/users/active');
        $activeResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم جلب المستخدمين النشطين بنجاح.')
            ->assertJsonPath('meta.total', 2);

        $this->assertTrue($activeResponse->json('data.0.is_active'));
        $this->assertTrue($activeResponse->json('data.1.is_active'));

        // Active users filtered by department
        $this->getJson("/api/v1/users/active?department_id={$department->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'مستخدم نشط 1');

        // Inactive users: 2 created
        $inactiveResponse = $this->getJson('/api/v1/users/inactive');
        $inactiveResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم جلب المستخدمين الموقفين بنجاح.')
            ->assertJsonPath('meta.total', 2);

        $this->assertFalse($inactiveResponse->json('data.0.is_active'));
        $this->assertFalse($inactiveResponse->json('data.1.is_active'));

        // Inactive users filtered by search
        $this->getJson('/api/v1/users/inactive?search=موقف 2')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'مستخدم موقف 2');
    }

    public function test_cannot_activate_user_while_all_their_departments_are_inactive_until_a_department_is_activated(): void
    {
        $inactiveDepartment = Department::factory()->inactive()->create(['name' => 'قسم المشتريات']);
        $employee = User::factory()->inactive()->forDepartment($inactiveDepartment, isActiveInDepartment: false)->create(['name' => 'موظف المشتريات']);

        // 1. Attempting to activate the employee while their only department is inactive -> 409 Conflict
        $this->patchJson("/api/v1/users/{$employee->id}/activate")
            ->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.code', 'USER_DEPARTMENT_INACTIVE')
            ->assertJsonPath('errors.department_id', $inactiveDepartment->id)
            ->assertJsonPath('errors.department_name', 'قسم المشتريات');

        $this->assertFalse($employee->fresh()->is_active);

        // 2. Activate the department first
        $this->patchJson("/api/v1/departments/{$inactiveDepartment->id}/activate")
            ->assertOk();

        // 3. Now activating the employee succeeds!
        $this->patchJson("/api/v1/users/{$employee->id}/activate")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_active', true);

        $this->assertTrue($employee->fresh()->is_active);

        // 4. User belonging to both an inactive department AND an active department can be activated
        $stillInactiveDept = Department::factory()->inactive()->create(['name' => 'قسم موقف']);
        $activeDept = Department::factory()->active()->create(['name' => 'قسم نشط']);
        $multiDeptUser = User::factory()
            ->inactive()
            ->forDepartment($stillInactiveDept, isActiveInDepartment: false)
            ->forDepartment($activeDept, isActiveInDepartment: true)
            ->create();

        $this->patchJson("/api/v1/users/{$multiDeptUser->id}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        // 5. Standalone inactive user (no departments) can still be activated directly
        $standalone = User::factory()->inactive()->create();
        $this->patchJson("/api/v1/users/{$standalone->id}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
    }

    public function test_can_upload_serve_replace_and_clear_user_image_while_rejecting_non_image_files(): void
    {
        Storage::fake('local');
        config()->set('filesystems.attachments_disk', 'local');

        // 1. Non-image file (e.g., PDF) in image field is strictly rejected -> 422
        $this->post('/api/v1/users', [
            'name' => 'مستخدم بملف غير صورة',
            'phone' => '770000090',
            'image' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);

        // 2. Creating user without image -> image is null
        $noImageResponse = $this->postJson('/api/v1/users', [
            'name' => 'مستخدم بدون صورة',
            'phone' => '770000091',
            'email' => 'noimage091@example.com',
        ]);
        $noImageResponse->assertCreated()
            ->assertJsonPath('data.user.image', null);

        // 3. Creating user WITH valid image -> stores image and returns signed URL
        $createWithImage = $this->post('/api/v1/users', [
            'name' => 'مستخدم بصورة شخصية',
            'phone' => '770000092',
            'email' => 'withimage092@example.com',
            'image' => UploadedFile::fake()->image('avatar.png', 300, 300),
        ], ['Accept' => 'application/json']);

        $createWithImage->assertCreated();
        $userId = $createWithImage->json('data.user.id');
        $imageUrl = $createWithImage->json('data.user.image');

        $this->assertIsString($imageUrl);
        $this->assertStringContainsString("/api/v1/users/{$userId}/image", $imageUrl);
        $this->assertStringContainsString('signature=', $imageUrl);

        $user = User::findOrFail($userId);
        $firstImagePath = $user->image;
        $this->assertNotNull($firstImagePath);
        Storage::disk('local')->assertExists($firstImagePath);

        // Signed URL serves the image inline in browser without Bearer token
        auth()->forgetGuards();
        $this->get($imageUrl)->assertOk();

        // Unsigned URL is rejected -> 403
        $this->getJson("/api/v1/users/{$userId}/image")->assertForbidden();

        // Re-authenticate as admin -> direct GET without signature ALSO works when authenticated via Bearer token!
        Sanctum::actingAs($this->admin, ['*']);
        $this->get("/api/v1/users/{$userId}/image")->assertOk();

        // 4. Replacing user image deletes old image file and stores new one
        $replaceResponse = $this->post("/api/v1/users/{$userId}", [
            '_method' => 'PATCH',
            'image' => UploadedFile::fake()->image('new-avatar.jpg', 400, 400),
        ], ['Accept' => 'application/json']);

        $replaceResponse->assertOk();
        $secondImagePath = $user->fresh()->image;
        $this->assertNotNull($secondImagePath);
        $this->assertNotSame($firstImagePath, $secondImagePath);
        Storage::disk('local')->assertMissing($firstImagePath);
        Storage::disk('local')->assertExists($secondImagePath);

        // 5. Clearing user image back to null removes file from storage and sets image = null
        $clearResponse = $this->patchJson("/api/v1/users/{$userId}", [
            'image' => null,
        ]);

        $clearResponse->assertOk()
            ->assertJsonPath('data.image', null);

        $this->assertNull($user->fresh()->image);
        Storage::disk('local')->assertMissing($secondImagePath);
    }

    public function test_can_create_and_update_user_with_custom_user_name_or_fallback_to_phone(): void
    {
        // 1. Create with explicit user_name -> keeps custom user_name instead of phone
        $created = $this->postJson('/api/v1/users', [
            'name' => 'خالد المطور',
            'phone' => '776100100',
            'email' => 'khaled100@example.com',
            'user_name' => 'khaled_dev',
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.user.phone', '776100100')
            ->assertJsonPath('data.user.user_name', 'khaled_dev');

        $userId = (int) $created->json('data.user.id');

        // 2. Duplicate user_name is rejected -> 422
        $this->postJson('/api/v1/users', [
            'name' => 'مستخدم آخر',
            'phone' => '776100101',
            'email' => 'other101@example.com',
            'user_name' => 'khaled_dev',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['user_name']);

        // 3. Create with empty user_name -> falls back to phone
        $fallbackCreate = $this->postJson('/api/v1/users', [
            'name' => 'سالم بدون يوزر',
            'phone' => '776100102',
            'email' => 'salem102@example.com',
            'user_name' => '',
        ]);

        $fallbackCreate->assertCreated()
            ->assertJsonPath('data.user.user_name', '776100102');

        // 4. Update with explicit user_name + new phone -> uses explicit user_name
        $this->putJson("/api/v1/users/{$userId}", [
            'phone' => '776100200',
            'user_name' => 'khaled_senior',
        ])->assertOk()
            ->assertJsonPath('data.phone', '776100200')
            ->assertJsonPath('data.user_name', 'khaled_senior');

        // 5. Update user_name ONLY (without phone) -> phone stays unchanged
        $this->patchJson("/api/v1/users/{$userId}", [
            'user_name' => 'khaled_lead',
        ])->assertOk()
            ->assertJsonPath('data.phone', '776100200')
            ->assertJsonPath('data.user_name', 'khaled_lead');

        // 6. Update with empty user_name (without phone) -> falls back to current phone
        $this->patchJson("/api/v1/users/{$userId}", [
            'user_name' => '',
        ])->assertOk()
            ->assertJsonPath('data.phone', '776100200')
            ->assertJsonPath('data.user_name', '776100200');
    }

    public function test_can_deactivate_and_activate_user_inside_specific_department_with_guards_and_permissions(): void
    {
        $salesDept = Department::factory()->active()->create(['name' => 'قسم المبيعات']);
        $techDept = Department::factory()->active()->create(['name' => 'قسم التقنية']);
        $inactiveDept = Department::factory()->inactive()->create(['name' => 'قسم موقف']);
        $unrelatedDept = Department::factory()->active()->create(['name' => 'قسم غير مرتبط']);

        $employee = User::withoutEvents(
            fn () => User::factory()
                ->active()
                ->forDepartment($salesDept, isActiveInDepartment: true)
                ->forDepartment($techDept, isActiveInDepartment: true)
                ->forDepartment($inactiveDept, isActiveInDepartment: false)
                ->create(['must_change_password' => false])
        );
        $employee->givePermissionTo(['departments.view']);

        // 1. Deactivate employee inside Sales ONLY via PATCH JSON
        $this->patchJson('/api/v1/users/department-status', [
            'user_id' => $employee->id,
            'department_id' => $salesDept->id,
            'active' => false,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم إيقاف المستخدم داخل القسم بنجاح.');

        $this->assertDatabaseHas('departments_users', [
            'user_id' => $employee->id,
            'department_id' => $salesDept->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('departments_users', [
            'user_id' => $employee->id,
            'department_id' => $techDept->id,
            'is_active' => true,
        ]);
        $this->assertTrue($employee->fresh()->is_active);

        // Employee cannot access deactivated Sales, but still accesses active Tech
        Sanctum::actingAs($employee->fresh(), ['*']);
        $this->getJson("/api/v1/departments/{$salesDept->id}")
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'DEPARTMENT_DEACTIVATED');
        $this->getJson("/api/v1/departments/{$techDept->id}")->assertOk();

        // 2. Duplicate deactivate inside Sales -> 409
        Sanctum::actingAs($this->admin->fresh(), ['*']);
        $this->patchJson('/api/v1/users/department-status', [
            'user_id' => $employee->id,
            'department_id' => $salesDept->id,
            'active' => false,
        ])->assertConflict()
            ->assertJsonPath('message', 'المستخدم موقف بالفعل داخل هذا القسم.');

        // 3. Cannot activate inside an inactive department -> 409
        $this->patchJson('/api/v1/users/department-status', [
            'user_id' => $employee->id,
            'department_id' => $inactiveDept->id,
            'active' => true,
        ])->assertConflict()
            ->assertJsonPath('errors.code', 'USER_DEPARTMENT_INACTIVE');

        // 4. Cannot change status for a department the user does not belong to -> 422
        $this->patchJson('/api/v1/users/department-status', [
            'user_id' => $employee->id,
            'department_id' => $unrelatedDept->id,
            'active' => false,
        ])->assertUnprocessable()
            ->assertJsonPath('errors.code', 'USER_NOT_IN_DEPARTMENT');

        // 5. Activate employee back inside Sales via POST form-data ("true") -> restores access
        $this->post('/api/v1/users/department-status', [
            'user_id' => $employee->id,
            'department_id' => $salesDept->id,
            'active' => 'true',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('message', 'تم تفعيل المستخدم داخل القسم بنجاح.');

        $this->assertDatabaseHas('departments_users', [
            'user_id' => $employee->id,
            'department_id' => $salesDept->id,
            'is_active' => true,
        ]);

        // 6. Duplicate activate -> 409
        $this->patchJson('/api/v1/users/department-status', [
            'user_id' => $employee->id,
            'department_id' => $salesDept->id,
            'active' => true,
        ])->assertConflict()
            ->assertJsonPath('message', 'المستخدم نشط بالفعل داخل هذا القسم.');

        // 7. Granular permission enforcement: users.activate ONLY cannot deactivate (403), users.deactivate ONLY cannot activate (403)
        $activatorOnly = User::withoutEvents(
            fn () => User::factory()->active()->create(['must_change_password' => false])
        );
        $activatorOnly->givePermissionTo('users.activate');
        Sanctum::actingAs($activatorOnly->fresh(), ['*']);

        $this->patchJson('/api/v1/users/department-status', [
            'user_id' => $employee->id,
            'department_id' => $salesDept->id,
            'active' => false,
        ])->assertForbidden();

        // 8. Cannot change own department status -> 409
        $this->admin->departments()->attach($salesDept->id, ['is_active' => true]);
        Sanctum::actingAs($this->admin->fresh(), ['*']);
        $this->patchJson('/api/v1/users/department-status', [
            'user_id' => $this->admin->id,
            'department_id' => $salesDept->id,
            'active' => false,
        ])->assertConflict();

        // 9. Activity log recorded
        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'users')
                ->where('event', 'deactivated')
                ->where('subject_id', $employee->id)
                ->exists()
        );
    }

    public function test_creating_user_queues_credentials_email_and_hides_temporary_password_in_response(): void
    {
        Queue::fake();

        $withEmail = $this->postJson('/api/v1/users', [
            'name' => 'سالم محسن',
            'phone' => '775551122',
            'user_name' => 'salem_mohsen',
            'email' => 'salem.mohsen@gmail.com',
        ])->assertCreated()
            ->assertJsonPath('data.credentials_email_queued', true);

        $this->assertArrayNotHasKey('temporary_password', $withEmail->json('data'));

        $queuedPassword = '';
        Queue::assertPushed(SendUserCredentialsEmailJob::class, static function (SendUserCredentialsEmailJob $job) use (&$queuedPassword): bool {
            $queuedPassword = $job->credentialsMessage->temporaryPassword;

            return $job->credentialsMessage->recipientEmail === 'salem.mohsen@gmail.com'
                && $job->credentialsMessage->userName === 'salem_mohsen'
                && $queuedPassword !== '';
        });

        $createdUser = User::query()->where('user_name', 'salem_mohsen')->firstOrFail();
        $this->assertTrue(Hash::check($queuedPassword, $createdUser->password));
    }

    public function test_queued_credentials_job_delivers_login_details_via_resend_http_gateway(): void
    {
        config([
            'email_service.driver' => 'resend',
            'email_service.resend.api_key' => 're_test_key',
            'email_service.resend.endpoint' => 'https://api.resend.com/emails',
            'email_service.from.address' => 'onboarding@resend.dev',
            'email_service.from.name' => 'مؤسسة وادي العين للتنمية الاجتماعية',
        ]);

        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'resend_cred_001'], 200),
        ]);

        $created = $this->postJson('/api/v1/users', [
            'name' => 'نورة محمد',
            'phone' => '776661133',
            'user_name' => 'noura_m',
            'email' => 'noura@gmail.com',
        ])->assertCreated()
            ->assertJsonPath('data.credentials_email_queued', true);

        $this->assertArrayNotHasKey('temporary_password', $created->json('data'));

        Http::assertSent(static function (HttpClientRequest $request): bool {
            return $request->url() === 'https://api.resend.com/emails'
                && $request->hasHeader('Authorization', 'Bearer re_test_key')
                && $request['to'] === ['noura@gmail.com']
                && str_contains((string) $request['html'], 'noura_m');
        });
    }

    public function test_user_image_url_resolves_proxy_headers_and_replaces_internal_docker_hosts(): void
    {
        Storage::fake('local');
        config()->set('filesystems.attachments_disk', 'local');
        config()->set('app.url', 'http://localhost:8080');

        $storedPath = UploadedFile::fake()->image('avatar.png', 200, 200)->store('users/images', 'local');
        $target = User::factory()->create([
            'must_change_password' => false,
            'image' => $storedPath,
        ]);

        // 1. Internal Docker host (e.g. backend-nginx) falls back to browser-accessible app.url (:8080)
        $internalResponse = $this->withHeaders([
            'Host' => 'backend-nginx',
        ])->getJson("/api/v1/users/{$target->id}");

        $internalResponse->assertOk();
        $fallbackUrl = (string) $internalResponse->json('data.image');
        $this->assertStringStartsWith('http://localhost:8080/api/v1/users/', $fallbackUrl);

        // Signed URL path serves the image when requested directly without Bearer auth
        auth()->forgetGuards();
        $parsedPath = parse_url($fallbackUrl, PHP_URL_PATH).'?'.parse_url($fallbackUrl, PHP_URL_QUERY);
        $this->get($parsedPath)->assertOk();

        // 2. Trusted proxy forwarded host/port/proto overrides internal Docker host
        ResponseCache::clear();
        Sanctum::actingAs($this->admin, ['*']);
        $proxiedResponse = $this->withServerVariables([
            'REMOTE_ADDR' => '172.18.0.10',
        ])->withHeaders([
            'Host' => 'backend-nginx',
            'X-Forwarded-Host' => 'localhost:3000',
            'X-Forwarded-Proto' => 'http',
            'X-Forwarded-Port' => '3000',
        ])->getJson("/api/v1/users/{$target->id}");

        $proxiedResponse->assertOk();
        $proxiedUrl = (string) $proxiedResponse->json('data.image');
        $this->assertStringStartsWith('http://localhost:3000/api/v1/users/', $proxiedUrl);
    }
}
