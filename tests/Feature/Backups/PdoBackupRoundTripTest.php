<?php

namespace Tests\Feature\Backups;

use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use App\Modules\Backups\Infrastructure\Services\PdoDatabaseRestorer;
use App\Modules\Backups\Infrastructure\Services\PdoMySqlDumper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Needs a real, EMPTY MySQL/MariaDB database; its tables are dropped. Skipped otherwise.
 *
 * BACKUP_TEST_DB_PORT=3306 BACKUP_TEST_DB_DATABASE=backup_test php artisan test --filter=PdoBackupRoundTripTest
 */
class PdoBackupRoundTripTest extends TestCase
{
    private const TABLES = ['bk_children', 'bk_parents', 'bk_skipped'];

    private string $workDir;

    protected function setUp(): void
    {
        parent::setUp();

        $database = (string) env('BACKUP_TEST_DB_DATABASE', '');

        if ($database === '') {
            $this->markTestSkipped('Set BACKUP_TEST_DB_DATABASE to run against a real MySQL/MariaDB server.');
        }

        $this->workDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'backup-round-trip-'.uniqid();
        File::ensureDirectoryExists($this->workDir);

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.host' => env('BACKUP_TEST_DB_HOST', '127.0.0.1'),
            'database.connections.mysql.port' => env('BACKUP_TEST_DB_PORT', '3306'),
            'database.connections.mysql.database' => $database,
            'database.connections.mysql.username' => env('BACKUP_TEST_DB_USERNAME', 'root'),
            'database.connections.mysql.password' => env('BACKUP_TEST_DB_PASSWORD', ''),
            'database.connections.mysql.dump.exclude_tables' => ['bk_skipped'],
            'backup.temp_directory' => $this->workDir,
        ]);
        DB::purge('mysql');

        $this->dropTables();
        $this->createTables();
    }

    protected function tearDown(): void
    {
        if (isset($this->workDir)) {
            $this->dropTables();
            DB::purge('mysql');
            File::deleteDirectory($this->workDir);
        }

        parent::tearDown();
    }

    public function test_restores_every_value_exactly_and_leaves_excluded_tables_alone(): void
    {
        $before = $this->snapshot();
        $dump = $this->dump();

        DB::table('bk_children')->delete();
        DB::table('bk_parents')->update(['title' => 'changed']);
        DB::table('bk_parents')->insert(['title' => 'added later', 'raw' => 'x']);
        DB::table('bk_skipped')->insert(['id' => 2]);

        (new PdoDatabaseRestorer)->restore($dump);

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(2, DB::table('bk_skipped')->count());
        $this->assertStringNotContainsString('bk_skipped', (string) file_get_contents($dump));
        $this->assertSame([basename($dump)], array_map('basename', File::files($this->workDir)));
    }

    public function test_puts_the_current_data_back_when_the_restore_fails_half_way(): void
    {
        $dump = $this->dump();
        file_put_contents($dump, "INSERT INTO `missing_table` VALUES (1);\n", FILE_APPEND);

        DB::table('bk_parents')->update(['title' => 'newer than the backup']);
        $current = $this->snapshot();

        try {
            (new PdoDatabaseRestorer)->restore($dump);
            $this->fail('Expected BackupFailedException.');
        } catch (BackupFailedException) {
            $this->assertSame($current, $this->snapshot());
            $this->assertSame([basename($dump)], array_map('basename', File::files($this->workDir)));
        }
    }

    public function test_refuses_to_make_an_incomplete_backup_when_the_database_has_a_view(): void
    {
        DB::statement('CREATE VIEW bk_view AS SELECT id FROM bk_parents');

        try {
            $this->expectException(BackupFailedException::class);
            $this->dump();
        } finally {
            $this->assertSame([], File::files($this->workDir));
        }
    }

    private function dump(): string
    {
        $path = $this->workDir.DIRECTORY_SEPARATOR.'dump.sql';
        (new PdoMySqlDumper)->excludeTables(['bk_skipped'])->dumpToFile($path);

        return $path;
    }

    private function createTables(): void
    {
        DB::statement("CREATE TABLE bk_parents (
            id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title varchar(255) NOT NULL DEFAULT 'a;b' COMMENT 'first;\nsecond',
            body longtext NULL,
            raw varbinary(255) NOT NULL,
            amount decimal(30,10) NULL,
            ratio double NULL,
            flags bit(9) NULL,
            data json NULL,
            title_length int GENERATED ALWAYS AS (char_length(title)) VIRTUAL,
            created_at timestamp NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        DB::statement('CREATE TABLE bk_children (
            id int NOT NULL PRIMARY KEY,
            parent_id bigint unsigned NOT NULL,
            CONSTRAINT bk_children_parent FOREIGN KEY (parent_id) REFERENCES bk_parents (id) ON DELETE CASCADE
        ) ENGINE=InnoDB');
        DB::statement('CREATE TABLE bk_skipped (id int NOT NULL PRIMARY KEY) ENGINE=InnoDB');

        DB::table('bk_parents')->insert([
            [
                'title' => "وادي العين 📁 'quoted' \"double\" back\\slash",
                'body' => "line one;\r\nline two;\n-- not a comment\nDELIMITER ;;\n\0\x1a\ttab",
                'raw' => implode('', array_map('chr', range(0, 254))),
                'amount' => '12345678901234567890.0123456789',
                'ratio' => 0.1,
                'data' => json_encode(['اسم' => "a\nb;\n\"c\"", 'path' => 'C:\\x']),
                'created_at' => '2026-12-31 23:30:00',
            ],
            [
                'title' => '',
                'body' => null,
                'raw' => '',
                'amount' => null,
                'ratio' => null,
                'data' => null,
                'created_at' => null,
            ],
            [
                // Larger than one INSERT batch
                'title' => 'large',
                'body' => str_repeat("نص طويل;\n", 60000),
                'raw' => "\0",
                'amount' => '-0.0000000001',
                'ratio' => 1.7976931348623157E+308,
                'data' => '[]',
                'created_at' => '2026-01-01 00:00:00',
            ],
        ]);
        DB::statement("UPDATE bk_parents SET flags = b'100000001' WHERE id = 1");
        // An id of 0 is renumbered on import unless NO_AUTO_VALUE_ON_ZERO is set
        DB::statement('UPDATE bk_parents SET id = 0 WHERE id = 2');
        DB::table('bk_children')->insert([['id' => 1, 'parent_id' => 0], ['id' => 2, 'parent_id' => 3]]);
        DB::table('bk_skipped')->insert(['id' => 1]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        // Hashing long and binary values keeps a failure message short and readable
        $readable = static fn (mixed $value): mixed => is_string($value) && (strlen($value) > 200 || ! mb_check_encoding($value, 'UTF-8'))
            ? strlen($value).' bytes, sha256 '.hash('sha256', $value)
            : $value;
        $rows = static fn (string $table): array => array_map(
            static fn (object $row): array => array_map($readable, (array) $row),
            DB::table($table)->orderBy('id')->get()->all()
        );
        // MySQL may spell out the table's own character set on its columns; it means the same
        $definition = static fn (string $table): string => str_replace(
            ' CHARACTER SET utf8mb4 COLLATE',
            ' COLLATE',
            array_values((array) DB::selectOne("SHOW CREATE TABLE {$table}"))[1]
        );

        return [
            'parents' => $rows('bk_parents'),
            'children' => $rows('bk_children'),
            'parents_definition' => preg_replace('/ AUTO_INCREMENT=\d+/', '', $definition('bk_parents')),
            'children_definition' => $definition('bk_children'),
        ];
    }

    private function dropTables(): void
    {
        DB::statement('DROP VIEW IF EXISTS bk_view');

        foreach (self::TABLES as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }
}
