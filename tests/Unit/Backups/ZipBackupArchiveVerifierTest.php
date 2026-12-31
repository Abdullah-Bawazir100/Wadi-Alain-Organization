<?php

namespace Tests\Unit\Backups;

use App\Modules\Backups\Domain\Exceptions\BackupCorruptedException;
use App\Modules\Backups\Infrastructure\Services\ZipBackupArchiveVerifier;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class ZipBackupArchiveVerifierTest extends TestCase
{
    #[DataProvider('validEntryNames')]
    public function test_accepts_a_dump_whichever_system_made_the_archive(string $entryName): void
    {
        $this->makeArchive($entryName);
        $this->expectNotToPerformAssertions();

        (new ZipBackupArchiveVerifier)->verify('backups_local', 'backup.zip');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validEntryNames(): array
    {
        return [
            'linux' => ['db-dumps/mysql-archive.sql'],
            'windows' => ['db-dumps\\mysql-archive.sql'],
        ];
    }

    public function test_rejects_an_archive_without_a_dump(): void
    {
        $this->makeArchive('users/photo.sql');
        $this->expectException(BackupCorruptedException::class);

        (new ZipBackupArchiveVerifier)->verify('backups_local', 'backup.zip');
    }

    private function makeArchive(string $entryName): void
    {
        Storage::fake('backups_local');
        config(['filesystems.disks.backups_local.driver' => 'local']);

        $zip = new ZipArchive;
        $zip->open(Storage::disk('backups_local')->path('backup.zip'), ZipArchive::CREATE);
        $zip->addFromString($entryName, 'SELECT 1;');
        $zip->close();
    }
}
