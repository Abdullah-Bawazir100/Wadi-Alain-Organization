<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApiThrottleAndIndexesTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_performance_indexes_exist_on_core_tables(): void
    {
        $activityLogTable = (string) config('activitylog.table_name', 'activity_log');

        $activityIndexes = collect(Schema::getIndexes($activityLogTable))->pluck('name')->all();
        $this->assertContains('activity_log_created_at_index', $activityIndexes);
        $this->assertContains('activity_log_log_name_created_at_index', $activityIndexes);
        $this->assertContains('activity_log_event_created_at_index', $activityIndexes);
        $this->assertContains('activity_log_log_name_subject_id_id_index', $activityIndexes);

        $pivotIndexes = collect(Schema::getIndexes('departments_users'))->pluck('name')->all();
        $this->assertContains('departments_users_user_id_is_active_index', $pivotIndexes);
        $this->assertContains('departments_users_department_id_is_active_index', $pivotIndexes);

        $userIndexes = collect(Schema::getIndexes('users'))->pluck('name')->all();
        $this->assertContains('users_is_active_index', $userIndexes);

        $departmentIndexes = collect(Schema::getIndexes('departments'))->pluck('name')->all();
        $this->assertContains('departments_is_active_index', $departmentIndexes);
    }

    public function test_api_endpoints_have_rate_limiting_and_change_password_enforces_strict_throttle(): void
    {
        $this->actingAsSuperAdmin();

        // Standard API routes carry the global api rate limiter (120/min)
        $this->getJson('/api/v1/departments')
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '120');

        $this->getJson('/api/v1/roles')
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '120');

        // Upload-capable write route carries stricter uploads limiter (30/min)
        $this->postJson('/api/v1/users', [])
            ->assertUnprocessable()
            ->assertHeader('X-RateLimit-Limit', '30');

        // auth/change-password enforces strict 10/min throttle -> 11th request returns 429
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson('/api/v1/auth/change-password', [])
                ->assertUnprocessable()
                ->assertHeader('X-RateLimit-Limit', '10');
        }

        $this->postJson('/api/v1/auth/change-password', [])
            ->assertTooManyRequests()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'عدد الطلبات كبير جداً. يرجى المحاولة لاحقاً.');
    }
}
