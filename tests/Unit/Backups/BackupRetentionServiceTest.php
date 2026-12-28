<?php

namespace Tests\Unit\Backups;

use App\Modules\Backups\Application\Services\BackupFingerprintStore;
use App\Modules\Backups\Application\Services\BackupRetentionService;
use App\Modules\Backups\Domain\Contracts\BackupArchiveVerifierInterface;
use App\Modules\Backups\Domain\Contracts\BackupFingerprintCalculatorInterface;
use App\Modules\Backups\Domain\Contracts\BackupRunnerInterface;
use App\Modules\Backups\Domain\Exceptions\BackupCorruptedException;
use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class BackupRetentionServiceTest extends TestCase
{
    public function test_deletes_old_backup_only_after_new_backup_passes_verification(): void
    {
        Storage::fake('backups_local');
        config([
            'backup.disk' => 'backups_local',
            'backup.backup.name' => 'wadi-alain-backups',
        ]);

        Storage::disk('backups_local')->put('wadi-alain-backups/backup-old.zip', 'old-valid-zip');

        $runner = Mockery::mock(BackupRunnerInterface::class);
        $runner->shouldReceive('run')->once()->with('backups_local')->andReturnUsing(static function (): void {
            Storage::disk('backups_local')->put('wadi-alain-backups/backup-new.zip', 'new-valid-zip-content');
        });

        $verifier = Mockery::mock(BackupArchiveVerifierInterface::class);
        $verifier->shouldReceive('verify')->once()->with('backups_local', 'wadi-alain-backups/backup-new.zip');

        $result = (new BackupRetentionService($runner, $verifier))->runWithAtomicRetention('backups_local');

        $this->assertSame('wadi-alain-backups/backup-new.zip', $result['path']);
        $this->assertSame(1, $result['deleted_old_count']);
        Storage::disk('backups_local')->assertMissing('wadi-alain-backups/backup-old.zip');
        Storage::disk('backups_local')->assertExists('wadi-alain-backups/backup-new.zip');
    }

    public function test_preserves_old_backup_and_deletes_corrupted_new_backup_when_verification_fails(): void
    {
        Storage::fake('backups_local');
        config([
            'backup.disk' => 'backups_local',
            'backup.backup.name' => 'wadi-alain-backups',
        ]);

        Storage::disk('backups_local')->put('wadi-alain-backups/backup-old.zip', 'old-valid-zip');

        $runner = Mockery::mock(BackupRunnerInterface::class);
        $runner->shouldReceive('run')->once()->with('backups_local')->andReturnUsing(static function (): void {
            Storage::disk('backups_local')->put('wadi-alain-backups/backup-corrupt.zip', 'broken');
        });

        $verifier = Mockery::mock(BackupArchiveVerifierInterface::class);
        $verifier->shouldReceive('verify')
            ->once()
            ->with('backups_local', 'wadi-alain-backups/backup-corrupt.zip')
            ->andThrow(new BackupCorruptedException);

        try {
            (new BackupRetentionService($runner, $verifier))->runWithAtomicRetention('backups_local');
            $this->fail('Expected BackupCorruptedException.');
        } catch (BackupCorruptedException) {
            Storage::disk('backups_local')->assertExists('wadi-alain-backups/backup-old.zip');
            Storage::disk('backups_local')->assertMissing('wadi-alain-backups/backup-corrupt.zip');
        }
    }

    public function test_preserves_old_backup_when_backup_runner_fails(): void
    {
        Storage::fake('backups_local');
        config([
            'backup.disk' => 'backups_local',
            'backup.backup.name' => 'wadi-alain-backups',
        ]);

        Storage::disk('backups_local')->put('wadi-alain-backups/backup-old.zip', 'old-valid-zip');

        $runner = Mockery::mock(BackupRunnerInterface::class);
        $runner->shouldReceive('run')->once()->andThrow(new BackupFailedException);

        $verifier = Mockery::mock(BackupArchiveVerifierInterface::class);
        $verifier->shouldNotReceive('verify');

        try {
            (new BackupRetentionService($runner, $verifier))->runWithAtomicRetention('backups_local');
            $this->fail('Expected BackupFailedException.');
        } catch (BackupFailedException) {
            Storage::disk('backups_local')->assertExists('wadi-alain-backups/backup-old.zip');
        }
    }

    public function test_inspect_changes_detects_identical_backup_and_triggers_when_zip_missing_or_changed(): void
    {
        Storage::fake('backups_local');
        config([
            'backup.disk' => 'backups_local',
            'backup.backup.name' => 'wadi-alain-backups',
        ]);

        $runner = Mockery::mock(BackupRunnerInterface::class);
        $verifier = Mockery::mock(BackupArchiveVerifierInterface::class);
        $calculator = Mockery::mock(BackupFingerprintCalculatorInterface::class);
        $store = new BackupFingerprintStore;

        $service = new BackupRetentionService($runner, $verifier, $calculator, $store);

        // 1. Fingerprint matches, ZIP exists -> unchanged = true
        Storage::disk('backups_local')->put('wadi-alain-backups/backup-1.zip', 'zip-data');
        $store->save('backups_local', 'wadi-alain-backups/backup-1.zip', 'hash-aaa');
        $calculator->shouldReceive('calculate')->once()->andReturn('hash-aaa');

        $this->assertTrue($service->inspectChanges('backups_local')['unchanged']);

        // 2. Fingerprint changed -> unchanged = false
        $calculator->shouldReceive('calculate')->once()->andReturn('hash-bbb');
        $this->assertFalse($service->inspectChanges('backups_local')['unchanged']);

        // 3. Fingerprint matches, but ZIP disappeared from disk -> unchanged = false
        Storage::disk('backups_local')->delete('wadi-alain-backups/backup-1.zip');
        $calculator->shouldReceive('calculate')->once()->andReturn('hash-aaa');
        $this->assertFalse($service->inspectChanges('backups_local')['unchanged']);
    }
}
