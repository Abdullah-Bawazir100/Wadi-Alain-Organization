<?php

namespace Tests\Feature\Backups;

use App\Models\User;
use App\Modules\Backups\Application\Jobs\RestoreBackupJob;
use App\Modules\Backups\Application\Jobs\RunBackupJob;
use App\Modules\Backups\Application\Services\BackupFingerprintStore;
use App\Modules\Backups\Domain\Contracts\BackupFingerprintCalculatorInterface;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class BackupApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_backup_endpoints_require_super_admin_and_enforce_exclusion_rules(): void
    {
        $regularUser = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $regularUser->givePermissionTo([
            SystemPermission::BACKUPS_CREATE->value,
            SystemPermission::BACKUPS_RESTORE->value,
        ]);

        // Unauthenticated -> 401
        $this->postJson('/api/v1/backups')->assertUnauthorized();
        $this->postJson('/api/v1/backups/restore', ['confirm' => true])->assertUnauthorized();

        // Non-super-admin even with direct permissions -> 403
        Sanctum::actingAs($regularUser, ['*']);
        $this->postJson('/api/v1/backups')->assertForbidden();
        $this->postJson('/api/v1/backups/restore', ['confirm' => true])->assertForbidden();

        // Verify requested excluded tables & included user files
        $excluded = (array) config('database.connections.mysql.dump.exclude_tables', []);
        foreach ([
            'activity_log',
            'cache',
            'cache_locks',
            'sessions',
            'jobs',
            'job_batches',
            'failed_jobs',
            'password_reset_tokens',
            'personal_access_tokens',
            'agent_conversations',
            'agent_conversation_messages',
        ] as $table) {
            $this->assertContains($table, $excluded, "Expected {$table} to be excluded from DB backups.");
        }

        $includedFiles = (array) config('backup.backup.source.files.include', []);
        $this->assertSame([], $includedFiles);
        $this->assertNotContains(storage_path('app/private/users'), $includedFiles);
    }

    public function test_super_admin_can_queue_manual_backup_and_restore_latest_backup(): void
    {
        Queue::fake();
        Storage::fake('backups_local');
        config([
            'backup.disk' => 'backups_local',
            'backup.queue' => 'backups',
            'backup.backup.name' => 'wadi-alain-backups',
        ]);

        $admin = $this->actingAsSuperAdmin();

        // 1. Trigger manual backup -> 202 Accepted & queued on `backups`
        $this->postJson('/api/v1/backups')
            ->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.disk', 'backups_local')
            ->assertJsonPath('data.queue', 'backups');

        Queue::assertPushedOn('backups', RunBackupJob::class, static fn (RunBackupJob $job): bool => $job->trigger === 'manual' && $job->actorId === $admin->id);

        // 2. Restore without confirm=true -> 422
        $this->postJson('/api/v1/backups/restore', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['confirm']);

        // 3. Conflict 409 when backup lock is actively held
        $lock = Cache::lock((string) config('backup.lock_key', 'system-backup:operation'), 60);
        $this->assertTrue($lock->get());

        try {
            $this->postJson('/api/v1/backups')
                ->assertConflict()
                ->assertJsonPath('errors.code', 'BACKUP_IN_PROGRESS');
        } finally {
            $lock->release();
        }
    }

    public function test_backup_requests_do_not_use_up_the_restore_limit(): void
    {
        Queue::fake();
        Storage::fake('backups_local');
        config([
            'backup.disk' => 'backups_local',
            'backup.backup.name' => 'wadi-alain-backups',
        ]);
        Storage::disk('backups_local')->put('wadi-alain-backups/backup-latest.zip', 'zip-bytes');
        $this->actingAsSuperAdmin();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/backups', ['confirm' => true])->assertStatus(202);
        }

        $this->postJson('/api/v1/backups', ['confirm' => true])->assertTooManyRequests();

        $this->postJson('/api/v1/backups/restore', ['confirm' => true])->assertStatus(202);
        $this->postJson('/api/v1/backups/restore', ['confirm' => true])->assertStatus(202);
        $this->postJson('/api/v1/backups/restore', ['confirm' => true])->assertTooManyRequests();
    }

    public function test_super_admin_restore_handles_missing_backup_and_queues_latest_valid_backup(): void
    {
        Queue::fake();
        Storage::fake('backups_local');
        config([
            'backup.disk' => 'backups_local',
            'backup.queue' => 'backups',
            'backup.backup.name' => 'wadi-alain-backups',
        ]);

        $admin = $this->actingAsSuperAdmin();

        // 1. Restore when no backup exists -> 404
        $this->postJson('/api/v1/backups/restore', ['confirm' => true])
            ->assertNotFound()
            ->assertJsonPath('errors.code', 'BACKUP_NOT_FOUND');

        // 2. Restore with valid backup present -> 202 Accepted & queued
        Storage::disk('backups_local')->put('wadi-alain-backups/backup-latest.zip', 'zip-bytes');

        $this->postJson('/api/v1/backups/restore', ['confirm' => true])
            ->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'queued');

        Queue::assertPushedOn('backups', RestoreBackupJob::class, static fn (RestoreBackupJob $job): bool => $job->backupPath === 'wadi-alain-backups/backup-latest.zip' && $job->actorId === $admin->id);

        $this->assertTrue(Activity::query()->where('log_name', 'backups')->where('event', 'backup_restore_requested')->exists());
    }

    public function test_manual_backup_stops_with_confirmation_when_identical_and_proceeds_with_confirm_true(): void
    {
        Queue::fake();
        Storage::fake('backups_local');
        config([
            'backup.disk' => 'backups_local',
            'backup.queue' => 'backups',
            'backup.backup.name' => 'wadi-alain-backups',
        ]);

        $this->actingAsSuperAdmin();

        Storage::disk('backups_local')->put('wadi-alain-backups/backup-existing.zip', 'zip-bytes');
        (new BackupFingerprintStore)->save('backups_local', 'wadi-alain-backups/backup-existing.zip', 'same-hash-123');

        $calculator = \Mockery::mock(BackupFingerprintCalculatorInterface::class);
        $calculator->shouldReceive('calculate')->once()->andReturn('same-hash-123');
        $this->app->instance(BackupFingerprintCalculatorInterface::class, $calculator);

        // 1. Without confirm -> 409 BACKUP_UNCHANGED with requires_confirmation = true, no job queued
        $this->postJson('/api/v1/backups')
            ->assertConflict()
            ->assertJsonPath('errors.code', 'BACKUP_UNCHANGED')
            ->assertJsonPath('errors.requires_confirmation', true);

        Queue::assertNothingPushed();

        // 2. With confirm: true -> bypasses check, queues RunBackupJob with force = true
        $this->postJson('/api/v1/backups', ['confirm' => true])
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'queued');

        Queue::assertPushedOn('backups', RunBackupJob::class, static fn (RunBackupJob $job): bool => $job->trigger === 'manual' && $job->force === true);
    }

    public function test_super_admin_can_list_download_and_restore_a_chosen_backup(): void
    {
        Queue::fake();
        Storage::fake('backups_local');
        config([
            'backup.disk' => 'backups_local',
            'backup.backup.name' => 'wadi-alain-backups',
        ]);
        $disk = Storage::disk('backups_local');
        $disk->put('wadi-alain-backups/backup-old.zip', 'old-bytes');
        $disk->put('wadi-alain-backups/backup-new.zip', 'new');
        $disk->put('wadi-alain-backups/last-fingerprint.json', '{}');
        $disk->put('secret.zip', 'outside the backup folder');
        touch($disk->path('wadi-alain-backups/backup-old.zip'), 1_800_000_000);
        touch($disk->path('wadi-alain-backups/backup-new.zip'), 1_800_000_060);

        $this->getJson('/api/v1/backups')->assertUnauthorized();
        $this->getJson('/api/v1/backups/download?name=backup-old.zip')->assertUnauthorized();

        $regularUser = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $regularUser->givePermissionTo(SystemPermission::BACKUPS_CREATE->value);
        Sanctum::actingAs($regularUser, ['*']);
        $this->getJson('/api/v1/backups')->assertForbidden();
        $this->getJson('/api/v1/backups/download?name=backup-old.zip')->assertForbidden();

        $this->actingAsSuperAdmin();
        $this->getJson('/api/v1/backups')
            ->assertOk()
            ->assertExactJsonStructure(['success', 'message', 'data' => ['*' => ['name', 'size_bytes', 'created_at']]])
            ->assertJsonPath('data.*.name', ['backup-new.zip', 'backup-old.zip'])
            ->assertJsonPath('data.1.size_bytes', 9)
            ->assertJsonPath('data.1.created_at', '2027-01-15T08:00:00.000000Z');

        $this->assertSame('old-bytes', $this->get('/api/v1/backups/download?name=backup-old.zip')
            ->assertOk()
            ->assertDownload('backup-old.zip')
            ->streamedContent());
        $this->assertTrue(Activity::query()->where('event', 'backup_downloaded')->exists());

        foreach (['../secret.zip', 'secret.zip', 'last-fingerprint.json', 'missing.zip'] as $name) {
            $this->getJson('/api/v1/backups/download?name='.urlencode($name))->assertNotFound();
        }

        $this->postJson('/api/v1/backups/restore', ['confirm' => true, 'name' => '../secret.zip'])->assertNotFound();
        Queue::assertNothingPushed();

        $this->postJson('/api/v1/backups/restore', ['confirm' => true, 'name' => 'backup-old.zip'])->assertStatus(202);
        Queue::assertPushed(RestoreBackupJob::class, static fn (RestoreBackupJob $job): bool => $job->backupPath === 'wadi-alain-backups/backup-old.zip');
    }
}
