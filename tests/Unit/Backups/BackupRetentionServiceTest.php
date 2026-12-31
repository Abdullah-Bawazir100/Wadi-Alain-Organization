<?php

namespace Tests\Unit\Backups;

use App\Modules\Backups\Application\Services\BackupFingerprintStore;
use App\Modules\Backups\Application\Services\BackupRetentionService;
use App\Modules\Backups\Domain\Contracts\BackupArchiveVerifierInterface;
use App\Modules\Backups\Domain\Contracts\BackupFingerprintCalculatorInterface;
use App\Modules\Backups\Domain\Contracts\BackupRunnerInterface;
use App\Modules\Backups\Domain\Exceptions\BackupCorruptedException;
use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use Illuminate\Support\Facades\Cache;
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
            'backup.keep_latest' => 1,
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

    public function test_keeps_the_latest_different_backups_and_deletes_older_and_identical_ones(): void
    {
        Storage::fake('backups_local');
        config([
            'backup.disk' => 'backups_local',
            'backup.backup.name' => 'wadi-alain-backups',
            'backup.keep_latest' => 3,
        ]);

        $contents = ['a', 'b', 'c', 'd', 'b', 'b', 'e'];
        $number = 0;

        $runner = Mockery::mock(BackupRunnerInterface::class);
        $runner->shouldReceive('run')->andReturnUsing(static function () use (&$number): void {
            $number++;
            Storage::disk('backups_local')->put("wadi-alain-backups/backup-{$number}.zip", "zip-{$number}");
            touch(Storage::disk('backups_local')->path("wadi-alain-backups/backup-{$number}.zip"), 1_800_000_000 + $number);
        });
        $verifier = Mockery::mock(BackupArchiveVerifierInterface::class);
        $verifier->shouldReceive('verify');
        $calculator = Mockery::mock(BackupFingerprintCalculatorInterface::class);
        $calculator->shouldReceive('calculate')->andReturnUsing(static function () use (&$number, $contents): string {
            return 'hash-'.$contents[$number];
        });

        $service = new BackupRetentionService($runner, $verifier, $calculator);
        $kept = [];

        foreach ($contents as $ignored) {
            $service->runWithAtomicRetention('backups_local');
            // The metadata file must be enough on its own: restores and cache:clear empty the cache
            Cache::flush();
            $kept[] = array_map(
                static fn (string $path): int => (int) preg_replace('/\D/', '', $path),
                $service->listBackupZipPaths('backups_local')
            );
        }

        $this->assertSame([
            [1],
            [1, 2],
            [1, 2, 3],
            [2, 3, 4],
            [3, 4, 5], // same content as 2, which is replaced
            [3, 4, 6], // same content as 5, which is replaced
            [4, 6, 7],
        ], $kept);
        $this->assertSame('wadi-alain-backups/backup-7.zip', $service->findLatestBackupPath('backups_local'));
    }
}
