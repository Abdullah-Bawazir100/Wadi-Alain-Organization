<?php

namespace Tests\Feature\Users;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class UserDepartmentRelationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_belong_to_multiple_departments_via_departments_users_pivot(): void
    {
        $tech = Department::factory()->create(['name' => 'قسم التقنية']);
        $hr = Department::factory()->create(['name' => 'قسم الموارد']);

        $user = User::factory()
            ->forDepartment($tech, isActiveInDepartment: true)
            ->forDepartment($hr, isActiveInDepartment: false)
            ->create();

        $this->assertTrue($user->is_active);
        $this->assertCount(2, $user->fresh()->departments);
        $this->assertCount(1, $tech->fresh()->users);
        $this->assertCount(1, $hr->fresh()->users);

        $this->assertDatabaseHas('departments_users', [
            'user_id' => $user->id,
            'department_id' => $tech->id,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('departments_users', [
            'user_id' => $user->id,
            'department_id' => $hr->id,
            'is_active' => false,
        ]);
    }

    public function test_user_can_exist_without_departments_and_deleting_department_preserves_user(): void
    {
        $standaloneUser = User::factory()->create();
        $this->assertCount(0, $standaloneUser->departments);

        $department = Department::factory()->create();
        $departmentUser = User::factory()->forDepartment($department)->create();

        $department->delete();

        $this->assertDatabaseHas('users', [
            'id' => $departmentUser->id,
        ]);
        $this->assertDatabaseMissing('departments_users', [
            'user_id' => $departmentUser->id,
            'department_id' => $department->id,
        ]);
        $this->assertCount(0, $departmentUser->fresh()->departments);
    }

    public function test_user_automatically_logs_activity_without_leaking_password(): void
    {
        $user = User::factory()->create(['name' => 'أحمد علي']);

        $log = Activity::query()
            ->where('log_name', 'users')
            ->where('event', 'created')
            ->where('subject_id', $user->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('تم إنشاء المستخدم (أحمد علي).', $log->description);
        $this->assertArrayNotHasKey('password', $log->attribute_changes?->get('attributes', []) ?? []);
    }
}
