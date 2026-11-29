<?php

namespace Tests\Feature\ActivityLogs;

use App\Models\Department;
use App\Models\User;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ActivityLogApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $authUser = User::withoutEvents(
            fn () => User::factory()->create(['must_change_password' => false])
        );

        Sanctum::actingAs($authUser, ['*']);
    }

    public function test_department_lifecycle_records_structured_activity_logs(): void
    {
        // Create -> auto-logged 'created'
        $createResponse = $this->postJson('/api/v1/departments', [
            'name' => 'قسم التطوير',
            'description' => 'تطوير البرمجيات',
        ]);
        $createResponse->assertCreated();
        $departmentId = $createResponse->json('data.id');

        // Update -> auto-logged 'updated'
        $this->putJson("/api/v1/departments/{$departmentId}", [
            'description' => 'تطوير الأنظمة والبرمجيات',
        ])->assertOk();

        // Deactivate -> semantic 'deactivated' (without duplicate 'updated')
        $this->patchJson("/api/v1/departments/{$departmentId}/deactivate")->assertOk();

        // Activate -> semantic 'activated' (without duplicate 'updated')
        $this->patchJson("/api/v1/departments/{$departmentId}/activate")->assertOk();

        $subjectLogs = $this->getJson("/api/v1/activity-logs/subject/departments/{$departmentId}");

        $subjectLogs->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 4);

        $events = collect($subjectLogs->json('data'))->pluck('event')->all();
        $this->assertSame(['تفعيل', 'إيقاف', 'تحديث', 'إنشاء'], $events);
    }

    public function test_can_filter_activity_logs_by_module_event_and_search(): void
    {
        Department::factory()->create(['name' => 'قسم المحاسبة']);

        app(ActivityLoggerInterface::class)->record(new RecordActivityDTO(
            logName: 'archive',
            event: ActivityEvent::ARCHIVED->value,
            description: 'تم أرشفة المستند رقم 101.',
            properties: ['document_number' => 101],
        ));

        $archiveLogs = $this->getJson('/api/v1/activity-logs?module=archive&event=archived');
        $archiveLogs->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.module', 'archive')
            ->assertJsonPath('data.0.event', 'أرشفة')
            ->assertJsonPath('data.0.properties.document_number', 101);

        $this->assertNotEmpty($archiveLogs->json('data.0.time_ago'));
        $this->assertIsString($archiveLogs->json('data.0.time_ago'));

        // Search must NOT match event or description on GET /api/v1/activity-logs
        $this->getJson('/api/v1/activity-logs?search='.urlencode('أرشفة'))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/activity-logs?search='.urlencode('المحاسبة'))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_can_show_single_activity_log_and_returns_404_when_missing(): void
    {
        Department::factory()->create(['name' => 'قسم التدقيق']);
        $log = Activity::query()->latest('id')->firstOrFail();

        $this->getJson("/api/v1/activity-logs/{$log->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $log->id)
            ->assertJsonPath('data.module', 'departments')
            ->assertJsonPath('data.event', 'إنشاء');

        $this->getJson('/api/v1/activity-logs/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'سجل النشاط غير موجود.');
    }

    public function test_can_fetch_activity_log_stats_globally_and_per_module(): void
    {
        $department = Department::factory()->create(['name' => 'قسم العمليات']);
        $this->patchJson("/api/v1/departments/{$department->id}/deactivate")->assertOk();

        app(ActivityLoggerInterface::class)->record(new RecordActivityDTO(
            logName: 'users',
            event: ActivityEvent::LOGGED_IN->value,
            description: 'تم تسجيل الدخول.',
        ));

        $globalStats = $this->getJson('/api/v1/activity-logs/stats');
        $globalStats->assertOk()
            ->assertJsonPath('data.total_logs', 3)
            ->assertJsonPath('data.today_logs', 3)
            ->assertJsonPath('data.by_module.departments', 2)
            ->assertJsonPath('data.by_module.users', 1)
            ->assertJsonPath('data.by_event.created', 1)
            ->assertJsonPath('data.by_event.deactivated', 1)
            ->assertJsonPath('data.by_event.logged_in', 1);

        $departmentStats = $this->getJson('/api/v1/activity-logs/stats?module=departments');
        $departmentStats->assertOk()
            ->assertJsonPath('data.total_logs', 2)
            ->assertJsonPath('data.by_module.departments', 2);
    }

    public function test_can_fetch_weekly_activity_stats_and_retrieve_logs_for_any_week(): void
    {
        $currentWeekStart = now()->startOfWeek(CarbonInterface::SATURDAY)->startOfDay();
        $currentWeekEnd = $currentWeekStart->copy()->addDays(6);
        $lastWeekStart = $currentWeekStart->copy()->subWeek();
        $lastWeekEnd = $lastWeekStart->copy()->addDays(6);

        // Saturday (day 0) and Monday (day 2) of current week
        $saturday = $currentWeekStart->copy()->addHours(10);
        $monday = $currentWeekStart->copy()->addDays(2)->addHours(10);
        // Sunday (day 1) of previous week
        $lastWeekSunday = $lastWeekStart->copy()->addDay()->addHours(10);

        Activity::create([
            'log_name' => 'departments',
            'event' => 'created',
            'description' => 'إنشاء قسم يوم السبت',
            'created_at' => $saturday,
            'updated_at' => $saturday,
        ]);

        Activity::create([
            'log_name' => 'departments',
            'event' => 'updated',
            'description' => 'تحديث قسم يوم الاثنين',
            'created_at' => $monday,
            'updated_at' => $monday,
        ]);

        Activity::create([
            'log_name' => 'departments',
            'event' => 'deleted',
            'description' => 'حذف سجل يوم الاثنين',
            'created_at' => $monday->copy()->addHour(),
            'updated_at' => $monday->copy()->addHour(),
        ]);

        Activity::create([
            'log_name' => 'departments',
            'event' => 'deactivated',
            'description' => 'إيقاف قسم يوم الاثنين',
            'created_at' => $monday->copy()->addHours(2),
            'updated_at' => $monday->copy()->addHours(2),
        ]);

        Activity::create([
            'log_name' => 'departments',
            'event' => 'activated',
            'description' => 'تفعيل قسم يوم الاثنين',
            'created_at' => $monday->copy()->addHours(3),
            'updated_at' => $monday->copy()->addHours(3),
        ]);

        Activity::create([
            'log_name' => 'archive',
            'event' => 'archived',
            'description' => 'أرشفة مستند يوم الاثنين',
            'created_at' => $monday->copy()->addHours(4),
            'updated_at' => $monday->copy()->addHours(4),
        ]);

        Activity::create([
            'log_name' => 'users',
            'event' => 'created',
            'description' => 'إنشاء مستخدم الأسبوع الماضي',
            'created_at' => $lastWeekSunday,
            'updated_at' => $lastWeekSunday,
        ]);

        // 1. Current week statistics (Saturday -> Friday)
        $currentStats = $this->getJson('/api/v1/activity-logs/stats/weekly');

        $currentStats->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.weekly_activity_statistics.week_start', $currentWeekStart->toDateString())
            ->assertJsonPath('data.weekly_activity_statistics.week_end', $currentWeekEnd->toDateString())
            ->assertJsonCount(7, 'data.weekly_activity_statistics.days')
            ->assertJsonPath('data.weekly_activity_statistics.days.0', [
                'day' => 'السبت',
                'date' => $currentWeekStart->toDateString(),
                'created' => 1,
                'updated' => 0,
                'deleted' => 0,
                'activated' => 0,
                'deactivated' => 0,
                'total' => 1,
            ])
            ->assertJsonPath('data.weekly_activity_statistics.days.2', [
                'day' => 'الاثنين',
                'date' => $monday->toDateString(),
                'created' => 0,
                'updated' => 1,
                'deleted' => 1,
                'activated' => 1,
                'deactivated' => 1,
                'archived' => 1,
                'total' => 5,
            ])
            ->assertJsonPath('data.weekly_activity_statistics.days.6.day', 'الجمعة')
            ->assertJsonPath('data.weekly_activity_statistics.days.6.date', $currentWeekEnd->toDateString())
            ->assertJsonPath('data.weekly_activity_statistics.week_total', 6);

        // 2. Previous week statistics via week_offset=1 or date=...
        $previousStats = $this->getJson('/api/v1/activity-logs/stats/weekly?week_offset=1');

        $previousStats->assertOk()
            ->assertJsonPath('data.weekly_activity_statistics.week_start', $lastWeekStart->toDateString())
            ->assertJsonPath('data.weekly_activity_statistics.week_end', $lastWeekEnd->toDateString())
            ->assertJsonPath('data.weekly_activity_statistics.days.1', [
                'day' => 'الأحد',
                'date' => $lastWeekSunday->toDateString(),
                'created' => 1,
                'updated' => 0,
                'deleted' => 0,
                'activated' => 0,
                'deactivated' => 0,
                'total' => 1,
            ])
            ->assertJsonPath('data.weekly_activity_statistics.week_total', 1);

        $previousStatsByDate = $this->getJson('/api/v1/activity-logs/stats/weekly?date='.$lastWeekStart->toDateString());
        $previousStatsByDate->assertOk()
            ->assertJsonPath('data.weekly_activity_statistics.week_total', 1);

        // 3. Retrieve detailed logs for previous week using its week_start date
        $lastWeekLogs = $this->getJson('/api/v1/activity-logs/weeks/'.$lastWeekStart->toDateString());

        $lastWeekLogs->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.week_start', $lastWeekStart->toDateString())
            ->assertJsonPath('meta.week_end', $lastWeekEnd->toDateString())
            ->assertJsonPath('data.0.description', 'إنشاء مستخدم الأسبوع الماضي');

        // 4. Reject invalid week parameter with 422
        $this->getJson('/api/v1/activity-logs/weeks/invalid-week')
            ->assertUnprocessable()
            ->assertJsonPath('success', false);
    }

    public function test_activity_log_validation_and_module_filtering_for_weekly_stats(): void
    {
        $saturday = now()->startOfWeek(CarbonInterface::SATURDAY)->addHours(9);

        Activity::create([
            'log_name' => 'departments',
            'event' => 'created',
            'description' => 'عملية قسم',
            'created_at' => $saturday,
            'updated_at' => $saturday,
        ]);

        Activity::create([
            'log_name' => 'users',
            'event' => 'created',
            'description' => 'عملية مستخدم',
            'created_at' => $saturday,
            'updated_at' => $saturday,
        ]);

        // Filter weekly stats by module=departments -> only 1 counted
        $this->getJson('/api/v1/activity-logs/stats/weekly?module=departments')
            ->assertOk()
            ->assertJsonPath('data.weekly_activity_statistics.week_total', 1)
            ->assertJsonPath('data.weekly_activity_statistics.days.0.created', 1);

        // Invalid date range on index -> 422
        $this->getJson('/api/v1/activity-logs?from_date=2026-11-20&to_date=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to_date']);

        // Invalid date format & negative offset on weekly stats -> 422
        $this->getJson('/api/v1/activity-logs/stats/weekly?date=20-11-2026&week_offset=-1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date', 'week_offset']);

        // Non-numeric IDs -> 404
        $this->getJson('/api/v1/activity-logs/abc')->assertNotFound();
        $this->getJson('/api/v1/activity-logs/subject/departments/abc')->assertNotFound();
    }

    public function test_activity_log_routes_require_authentication_and_changed_password(): void
    {
        auth()->forgetGuards();
        $this->getJson('/api/v1/activity-logs')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'غير مصرح بالدخول. يرجى تسجيل الدخول أولاً.');

        $pendingUser = User::withoutEvents(
            fn () => User::factory()->create(['must_change_password' => true])
        );
        Sanctum::actingAs($pendingUser, ['auth:change-password']);

        $this->getJson('/api/v1/activity-logs/stats/weekly')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'PASSWORD_CHANGE_REQUIRED');
    }

    public function test_can_filter_activity_logs_by_period_week_month_or_all_and_by_event_or_causer_search(): void
    {
        $causer = User::withoutEvents(
            fn () => User::factory()->create(['name' => 'سالم المشرف', 'user_name' => 'salem_admin'])
        );

        $threeDaysAgo = now()->subDays(3);
        $fifteenDaysAgo = now()->subDays(15);
        $fortyFiveDaysAgo = now()->subDays(45);

        Activity::create([
            'log_name' => 'departments',
            'event' => 'created',
            'description' => 'عملية قبل 3 أيام',
            'causer_type' => User::class,
            'causer_id' => $causer->id,
            'created_at' => $threeDaysAgo,
            'updated_at' => $threeDaysAgo,
        ]);

        Activity::create([
            'log_name' => 'departments',
            'event' => 'updated',
            'description' => 'عملية قبل 15 يوما',
            'created_at' => $fifteenDaysAgo,
            'updated_at' => $fifteenDaysAgo,
        ]);

        Activity::create([
            'log_name' => 'departments',
            'event' => 'deactivated',
            'description' => 'عملية قبل 45 يوما',
            'created_at' => $fortyFiveDaysAgo,
            'updated_at' => $fortyFiveDaysAgo,
        ]);

        // Last week -> 1 log (3 days ago)
        $this->getJson('/api/v1/activity-logs?period=week')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.description', 'عملية قبل 3 أيام');

        // Last month -> 2 logs (3 days ago + 15 days ago)
        $this->getJson('/api/v1/activity-logs?period=month')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // All (explicit & default) -> all 3 logs
        $this->getJson('/api/v1/activity-logs?period=all')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->getJson('/api/v1/activity-logs')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        // Filter by event using official Arabic label (إنشاء / تحديث / إيقاف)
        $this->getJson('/api/v1/activity-logs?event='.urlencode('إنشاء'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.event', 'إنشاء');

        $this->getJson('/api/v1/activity-logs?event='.urlencode('تحديث'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.event', 'تحديث');

        $this->getJson('/api/v1/activity-logs?event='.urlencode('إيقاف'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.event', 'إيقاف');

        // Search by user (causer) name only
        $this->getJson('/api/v1/activity-logs?search='.urlencode('سالم المشرف'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.causer.name', 'سالم المشرف');

        // Search by user_name, description, or event must NOT match on GET /api/v1/activity-logs
        $this->getJson('/api/v1/activity-logs?search=salem_admin')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/activity-logs?search='.urlencode('عملية قبل 15 يوما'))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/activity-logs?search='.urlencode('إنشاء'))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/activity-logs?search='.urlencode('تحديث'))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/activity-logs?search=created')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        // Invalid period -> 422
        $this->getJson('/api/v1/activity-logs?period=day')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['period']);
    }

    public function test_can_filter_activity_logs_by_period_today(): void
    {
        $today = now();
        $yesterday = now()->subDay();

        Activity::create([
            'log_name' => 'departments',
            'event' => 'created',
            'description' => 'عملية اليوم',
            'created_at' => $today,
            'updated_at' => $today,
        ]);

        Activity::create([
            'log_name' => 'departments',
            'event' => 'updated',
            'description' => 'عملية أمس',
            'created_at' => $yesterday,
            'updated_at' => $yesterday,
        ]);

        $this->getJson('/api/v1/activity-logs?period=today')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.description', 'عملية اليوم');
    }

    public function test_can_filter_activity_logs_by_every_existing_event_type_and_returns_events_in_meta(): void
    {
        foreach (ActivityEvent::cases() as $eventCase) {
            Activity::create([
                'log_name' => 'system',
                'event' => $eventCase->value,
                'description' => 'اختبار عملية '.$eventCase->label(),
            ]);
        }

        $totalEvents = count(ActivityEvent::cases());

        // Response meta includes all available events for frontend dropdown
        $this->getJson('/api/v1/activity-logs')
            ->assertOk()
            ->assertJsonPath('meta.total', $totalEvents)
            ->assertJsonPath('meta.events', ActivityEvent::options());

        // Filter by every single existing event (both English key and official Arabic label)
        foreach (ActivityEvent::cases() as $eventCase) {
            $this->getJson('/api/v1/activity-logs?event='.urlencode($eventCase->value))
                ->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.event', $eventCase->label());

            $this->getJson('/api/v1/activity-logs?event='.urlencode($eventCase->label()))
                ->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.event', $eventCase->label());
        }

        // event=all and event=الكل return all logs
        $this->getJson('/api/v1/activity-logs?event=all')
            ->assertOk()
            ->assertJsonPath('meta.total', $totalEvents);

        $this->getJson('/api/v1/activity-logs?event='.urlencode('الكل'))
            ->assertOk()
            ->assertJsonPath('meta.total', $totalEvents);

        // Invalid or multi-value event -> 422
        $this->getJson('/api/v1/activity-logs?event=unknown_event')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['event']);

        $this->getJson('/api/v1/activity-logs?event=created,updated')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['event']);
    }
}
