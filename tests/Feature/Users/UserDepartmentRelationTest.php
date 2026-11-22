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

    public function test_user_can_belong_to_a_department_and_department_lists_its_users(): void
    {
        $department = Department::factory()->create(['name' => 'قسم التقنية']);
        $users = User::factory()->count(2)->forDepartment($department)->create();

        $this->assertTrue($users[0]->is_active);
        $this->assertSame($department->id, $users[0]->department->id);
        $this->assertCount(2, $department->fresh()->users);
    }

    public function test_user_can_exist_without_a_department_and_null_on_delete_preserves_user(): void
    {
        $standaloneUser = User::factory()->create(['department_id' => null]);
        $this->assertNull($standaloneUser->department);

        $department = Department::factory()->create();
        $departmentUser = User::factory()->forDepartment($department)->create();

        $department->delete();

        $departmentUser->refresh();
        $this->assertDatabaseHas('users', [
            'id' => $departmentUser->id,
            'department_id' => null,
        ]);
        $this->assertNull($departmentUser->department_id);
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
