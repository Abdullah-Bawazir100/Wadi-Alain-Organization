<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class SettingsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_fetch_default_settings_and_seeder_does_not_overwrite_custom_values(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.password_min_length', 8)
            ->assertJsonPath('data.login_max_attempts', 5)
            ->assertJsonPath('data.login_lockout_minutes', 15);

        $this->patchJson('/api/v1/settings', [
            'password_min_length' => 12,
        ])->assertOk()
            ->assertJsonPath('data.password_min_length', 12);

        // Re-running seeder preserves customized 12
        $this->seed(SystemSettingsSeeder::class);

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.password_min_length', 12)
            ->assertJsonPath('data.login_max_attempts', 5)
            ->assertJsonPath('data.login_lockout_minutes', 15);
    }

    public function test_settings_update_validates_bounds_and_records_activity_log(): void
    {
        $admin = $this->actingAsSuperAdmin();

        // Empty payload rejected
        $this->patchJson('/api/v1/settings', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings']);

        // Out-of-bounds values rejected
        $this->putJson('/api/v1/settings', [
            'password_min_length' => 4,
            'login_max_attempts' => 0,
            'login_lockout_minutes' => 2000,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'password_min_length',
                'login_max_attempts',
                'login_lockout_minutes',
            ]);

        // Valid partial update succeeds and logs old/new values
        $this->patchJson('/api/v1/settings', [
            'password_min_length' => 10,
            'login_max_attempts' => 4,
        ])->assertOk()
            ->assertJsonPath('data.password_min_length', 10)
            ->assertJsonPath('data.login_max_attempts', 4)
            ->assertJsonPath('data.login_lockout_minutes', 15);

        $log = Activity::query()
            ->where('log_name', 'settings')
            ->where('event', 'updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->causer_id);
        $this->assertSame(['password_min_length' => 8, 'login_max_attempts' => 5], $log->properties['old']);
        $this->assertSame(['password_min_length' => 10, 'login_max_attempts' => 4], $log->properties['new']);
    }

    public function test_updating_password_min_length_immediately_enforces_new_length_across_password_endpoints(): void
    {
        $this->actingAsSuperAdmin();

        // Increase minimum password length to 11 characters
        $this->patchJson('/api/v1/settings', [
            'password_min_length' => 11,
        ])->assertOk();

        // 1. Existing user with an older 8-char password can still log in normally
        $employee = User::factory()->create([
            'user_name' => 'emp_user',
            'email' => 'emp@gmail.com',
            'password' => 'Old8Char',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        auth()->forgetGuards();
        $loginResponse = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'user_name' => 'emp_user',
            'password' => 'Old8Char',
        ])->assertOk();

        $employeeToken = $loginResponse->json('data.token');

        // 2. Profile password update rejects 10-character password with dynamic 11-char Arabic message
        $this->withToken($employeeToken)
            ->patchJson('/api/v1/auth/me/password', [
                'new_password' => 'TenChars10',
                'new_password_confirmation' => 'TenChars10',
            ])->assertUnprocessable()
            ->assertJsonPath('errors.new_password.0', 'كلمة المرور الجديدة يجب ألا تقل عن 11 حرفا.');

        // 3. Profile password update accepts 11-character password
        $this->withToken($employeeToken)
            ->patchJson('/api/v1/auth/me/password', [
                'new_password' => 'ElevenChr11',
                'new_password_confirmation' => 'ElevenChr11',
            ])->assertOk();

        $this->assertTrue(Hash::check('ElevenChr11', $employee->fresh()->password));

        // 4. First-time change-password endpoint also enforces 11 characters dynamically
        $newUser = User::factory()->create([
            'password' => 'Temp66',
            'email' => 'newemp@gmail.com',
            'is_active' => true,
            'must_change_password' => true,
        ]);
        Sanctum::actingAs($newUser, ['auth:change-password']);

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'Temp66',
            'new_password' => 'TenChars10',
            'new_password_confirmation' => 'TenChars10',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.new_password.0', 'كلمة المرور الجديدة يجب ألا تقل عن 11 حرفا.');

        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'Temp66',
            'new_password' => 'ElevenChr11',
            'new_password_confirmation' => 'ElevenChr11',
        ])->assertOk();
    }

    public function test_updating_login_max_attempts_and_lockout_minutes_immediately_controls_login_lockout(): void
    {
        $this->actingAsSuperAdmin();

        // Set max failed attempts = 3, lockout duration = 4 minutes
        $this->putJson('/api/v1/settings', [
            'password_min_length' => 8,
            'login_max_attempts' => 3,
            'login_lockout_minutes' => 4,
        ])->assertOk();

        User::factory()->create([
            'user_name' => 'lock_test_user',
            'password' => 'CorrectPass123',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        auth()->forgetGuards();

        // 1st failed attempt -> remaining_attempts = 2
        $this->withoutToken()->postJson('/api/v1/auth/login', [
            'user_name' => 'lock_test_user',
            'password' => 'Wrong1',
        ])->assertUnauthorized()
            ->assertJsonPath('errors.remaining_attempts', 2);

        // 2nd failed attempt -> remaining_attempts = 1
        $this->withoutToken()->postJson('/api/v1/auth/login', [
            'user_name' => 'lock_test_user',
            'password' => 'Wrong2',
        ])->assertUnauthorized()
            ->assertJsonPath('errors.remaining_attempts', 1);

        // 3rd failed attempt -> locks immediately with 429 TOO_MANY_LOGIN_ATTEMPTS (<= 240 seconds)
        $lockResponse = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'user_name' => 'lock_test_user',
            'password' => 'Wrong3',
        ]);

        $lockResponse->assertStatus(429)
            ->assertJsonPath('errors.code', 'TOO_MANY_LOGIN_ATTEMPTS');

        $retryAfter = (int) $lockResponse->json('errors.retry_after_seconds');
        $this->assertLessThanOrEqual(240, $retryAfter);
        $this->assertGreaterThan(180, $retryAfter);

        // After 4 minutes + 1 second, lockout expires and user logs in normally
        $this->travel(241)->seconds();

        $this->withoutToken()->postJson('/api/v1/auth/login', [
            'user_name' => 'lock_test_user',
            'password' => 'CorrectPass123',
        ])->assertOk();
    }

    public function test_can_read_validate_and_update_backup_schedule_time_in_settings(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.backup_schedule_time', '02:00');

        // Invalid time formats rejected
        $this->patchJson('/api/v1/settings', ['backup_schedule_time' => '25:00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['backup_schedule_time']);

        $this->patchJson('/api/v1/settings', ['backup_schedule_time' => '3:5'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['backup_schedule_time']);

        // Valid 24-hour HH:MM time saved and returned
        $this->patchJson('/api/v1/settings', ['backup_schedule_time' => '03:30'])
            ->assertOk()
            ->assertJsonPath('data.backup_schedule_time', '03:30');

        $this->assertDatabaseHas('system_settings', [
            'key' => 'backup_schedule_time',
            'value' => '03:30',
            'group' => 'backups',
        ]);

        // Re-running seeder does NOT overwrite customized backup schedule time
        $this->seed(SystemSettingsSeeder::class);

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.backup_schedule_time', '03:30');
    }
}
