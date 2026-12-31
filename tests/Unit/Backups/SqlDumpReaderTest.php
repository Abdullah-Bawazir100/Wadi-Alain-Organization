<?php

namespace Tests\Unit\Backups;

use App\Modules\Backups\Domain\Contracts\DatabaseRestorerInterface;
use App\Modules\Backups\Domain\Exceptions\BackupCorruptedException;
use App\Modules\Backups\Infrastructure\Services\PdoDatabaseRestorer;
use App\Modules\Backups\Infrastructure\Services\PdoMySqlDumper;
use App\Modules\Backups\Infrastructure\Services\SqlDumpReader;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Backup\Tasks\Backup\DbDumperFactory;
use Spatie\DbDumper\Databases\MySql;
use Tests\TestCase;

class SqlDumpReaderTest extends TestCase
{
    public function test_splits_statements_only_at_line_ends_and_skips_comments(): void
    {
        $path = $this->sqlFile(implode("\n", [
            '/*M!999999\- enable the sandbox mode */ ',
            '-- MariaDB dump',
            '/*!40101 SET NAMES utf8mb4 */;',
            'CREATE TABLE `a` (',
            '  `id` int',
            ');',
            "INSERT INTO `a` VALUES ('x; -- y\\n;');",
            '',
        ]));

        $statements = iterator_to_array((new SqlDumpReader)->statements($path), false);

        $this->assertSame([
            '/*!40101 SET NAMES utf8mb4 */;',
            "CREATE TABLE `a` (\n  `id` int\n);",
            "INSERT INTO `a` VALUES ('x; -- y\\n;');",
        ], $statements);
    }

    #[DataProvider('damagedDumps')]
    public function test_rejects_damaged_or_unsupported_dumps(string $sql): void
    {
        $this->expectException(BackupCorruptedException::class);

        (new SqlDumpReader)->assertComplete($this->sqlFile($sql));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function damagedDumps(): array
    {
        return [
            'cut in the middle' => ["CREATE TABLE `a` (`id` int);\nINSERT INTO `a` VALUES (1"],
            'no tables' => ["SET NAMES utf8mb4;\n"],
            'triggers' => ["CREATE TABLE `a` (`id` int);\nDELIMITER ;;\n"],
        ];
    }

    public function test_the_engine_setting_selects_the_dumper_and_the_restorer(): void
    {
        config(['backup.database_engine' => 'pdo']);
        $this->assertInstanceOf(PdoDatabaseRestorer::class, $this->app->make(DatabaseRestorerInterface::class));
        $this->assertInstanceOf(PdoMySqlDumper::class, DbDumperFactory::createFromConnection('mysql'));

        config(['backup.database_engine' => 'cli']);
        $this->assertSame(MySql::class, DbDumperFactory::createFromConnection('mysql')::class);
    }

    private function sqlFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sql-dump-');
        $this->assertNotFalse($path);
        file_put_contents($path, $contents);
        $this->beforeApplicationDestroyed(static fn () => @unlink($path));

        return $path;
    }
}
