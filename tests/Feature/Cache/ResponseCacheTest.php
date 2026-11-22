<?php

namespace Tests\Feature\Cache;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\ResponseCache\Facades\ResponseCache;
use Tests\TestCase;

class ResponseCacheTest extends TestCase
{
    use RefreshDatabase;

    private User $authUser;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'responsecache.enabled' => true,
            'responsecache.debug.enabled' => true,
        ]);

        ResponseCache::clear();

        $this->authUser = User::withoutEvents(
            fn () => User::factory()->create(['must_change_password' => false])
        );

        Sanctum::actingAs($this->authUser, ['*']);
    }

    public function test_departments_get_endpoint_is_cached_even_for_ajax_and_invalidated_on_write(): void
    {
        Department::factory()->active()->create(['name' => 'قسم أول']);

        // 1. First request (with AJAX header like Axios) -> MISS
        $first = $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->getJson('/api/v1/departments');

        $first->assertOk()
            ->assertHeader('X-Cache-Status', 'MISS')
            ->assertJsonPath('meta.total', 1);

        // 2. Second request -> HIT from cache
        $second = $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->getJson('/api/v1/departments');

        $second->assertOk()
            ->assertHeader('X-Cache-Status', 'HIT')
            ->assertJsonPath('meta.total', 1);

        // 3. Creating a department invalidates the cache automatically
        $this->postJson('/api/v1/departments', ['name' => 'قسم ثان'])
            ->assertCreated();

        // 4. Next GET returns fresh data (MISS)
        $afterWrite = $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->getJson('/api/v1/departments');

        $afterWrite->assertOk()
            ->assertHeader('X-Cache-Status', 'MISS')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_activity_log_weekly_stats_is_cached_and_invalidated_when_new_activity_occurs(): void
    {
        $first = $this->getJson('/api/v1/activity-logs/stats/weekly');
        $first->assertOk()
            ->assertHeader('X-Cache-Status', 'MISS')
            ->assertJsonPath('data.weekly_activity_statistics.week_total', 0);

        $second = $this->getJson('/api/v1/activity-logs/stats/weekly');
        $second->assertOk()
            ->assertHeader('X-Cache-Status', 'HIT')
            ->assertJsonPath('data.weekly_activity_statistics.week_total', 0);

        // Creating a department triggers an activity log -> invalidates cache
        $this->postJson('/api/v1/departments', ['name' => 'قسم جديد'])->assertCreated();

        $afterActivity = $this->getJson('/api/v1/activity-logs/stats/weekly');
        $afterActivity->assertOk()
            ->assertHeader('X-Cache-Status', 'MISS')
            ->assertJsonPath('data.weekly_activity_statistics.week_total', 1);
    }

    public function test_auth_me_is_never_cached_and_cache_cannot_bypass_auth_guards(): void
    {
        // Warm cache as authenticated user
        $this->getJson('/api/v1/departments/stats')
            ->assertOk()
            ->assertHeader('X-Cache-Status', 'MISS');

        $this->getJson('/api/v1/departments/stats')
            ->assertOk()
            ->assertHeader('X-Cache-Status', 'HIT');

        // /auth/me must not be cached
        $meResponse = $this->getJson('/api/v1/auth/me');
        $meResponse->assertOk();
        $this->assertNull($meResponse->headers->get('X-Cache-Status'));

        // Unauthenticated user must still get 401 (never served from cache!)
        auth()->forgetGuards();
        $this->getJson('/api/v1/departments/stats')->assertUnauthorized();

        // User who hasn't changed default password must still get 403
        $pendingUser = User::withoutEvents(
            fn () => User::factory()->create(['must_change_password' => true])
        );
        Sanctum::actingAs($pendingUser, ['auth:change-password']);
        $this->getJson('/api/v1/departments/stats')->assertForbidden();
    }
}
