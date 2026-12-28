<?php

namespace Tests\Unit\Backups;

use App\Modules\Backups\Domain\Contracts\DatabaseRestorerInterface;
use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use App\Modules\Backups\Infrastructure\Services\MysqlCliDatabaseRestorer;
use Tests\TestCase;

class MysqlCliDatabaseRestorerTest extends TestCase
{
    public function test_container_resolves_database_restorer_interface_to_mysql_cli_restorer(): void
    {
        $resolved = $this->app->make(DatabaseRestorerInterface::class);

        $this->assertInstanceOf(MysqlCliDatabaseRestorer::class, $resolved);
    }

    public function test_restore_throws_when_sql_file_is_missing_or_empty(): void
    {
        $restorer = new MysqlCliDatabaseRestorer;

        try {
            $restorer->restore(sys_get_temp_dir().'/does-not-exist-backup.sql');
            $this->fail('Expected BackupFailedException for missing SQL file.');
        } catch (BackupFailedException) {
            $this->assertTrue(true);
        }

        $emptyFile = tempnam(sys_get_temp_dir(), 'empty-sql-');
        $this->assertNotFalse($emptyFile);

        try {
            $this->expectException(BackupFailedException::class);
            $restorer->restore($emptyFile);
        } finally {
            @unlink($emptyFile);
        }
    }

    public function test_restore_throws_for_unsupported_database_driver(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.driver' => 'sqlite',
        ]);

        $sqlFile = tempnam(sys_get_temp_dir(), 'valid-sql-');
        $this->assertNotFalse($sqlFile);
        file_put_contents($sqlFile, 'SELECT 1;');

        try {
            $this->expectException(BackupFailedException::class);
            (new MysqlCliDatabaseRestorer)->restore($sqlFile);
        } finally {
            @unlink($sqlFile);
        }
    }
}
