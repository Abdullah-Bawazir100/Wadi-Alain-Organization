<?php

namespace App\Modules\Backups\Infrastructure\Services;

use App\Modules\Backups\Domain\Contracts\BackupFingerprintCalculatorInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class DatabaseAndFilesFingerprintCalculator implements BackupFingerprintCalculatorInterface
{
    public function calculate(): string
    {
        $dbState = $this->databaseFingerprint();
        $filesState = $this->filesFingerprint();

        $payload = json_encode([
            'db' => $dbState,
            'files' => $filesState,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash('sha256', $payload !== false ? $payload : '');
    }

    /**
     * @return array<string, string|int|null>
     */
    private function databaseFingerprint(): array
    {
        $connectionName = (string) config('database.default', 'mysql');
        $connection = DB::connection($connectionName);
        $driver = $connection->getDriverName();

        $excluded = array_map(
            'strtolower',
            (array) config("database.connections.{$connectionName}.dump.exclude_tables", [])
        );

        $tables = $this->listTables($connectionName, $driver);
        $includedTables = array_values(array_filter(
            $tables,
            static fn (string $table): bool => ! in_array(strtolower($table), $excluded, true)
        ));
        sort($includedTables);

        if ($includedTables === []) {
            return [];
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $quoted = implode(', ', array_map(
                static fn (string $table): string => '`'.str_replace('`', '``', $table).'`',
                $includedTables
            ));

            $rows = $connection->select("CHECKSUM TABLE {$quoted}");
            $result = [];

            foreach ($rows as $row) {
                $rawTable = (string) ($row->Table ?? '');
                $shortTable = str_contains($rawTable, '.')
                    ? substr($rawTable, strrpos($rawTable, '.') + 1)
                    : $rawTable;
                $result[$shortTable] = $row->Checksum ?? null;
            }

            ksort($result);

            return $result;
        }

        // Portable deterministic fallback for SQLite/other drivers (e.g., automated tests)
        $result = [];

        foreach ($includedTables as $table) {
            $rows = $connection->table($table)->get()->map(static fn (object $row): array => (array) $row)->all();
            $encoded = json_encode($rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $result[$table] = hash('sha256', $encoded !== false ? $encoded : '');
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function listTables(string $connectionName, string $driver): array
    {
        $schema = Schema::connection($connectionName);

        if (method_exists($schema, 'getTableListing')) {
            /** @var list<string> $listing */
            $listing = $schema->getTableListing();

            return array_values(array_map(
                static fn (string $name): string => str_contains($name, '.')
                    ? substr($name, strrpos($name, '.') + 1)
                    : $name,
                $listing
            ));
        }

        $connection = DB::connection($connectionName);

        if ($driver === 'sqlite') {
            return array_map(
                static fn (object $row): string => (string) $row->name,
                $connection->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")
            );
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function filesFingerprint(): array
    {
        /** @var list<string> $includeDirs */
        $includeDirs = (array) config('backup.backup.source.files.include', []);
        $relativeBase = rtrim((string) config('backup.backup.source.files.relative_path', storage_path('app/private')), '/\\');
        $entries = [];

        foreach ($includeDirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $fileInfo) {
                if (! $fileInfo instanceof SplFileInfo || ! $fileInfo->isFile()) {
                    continue;
                }

                $realPath = $fileInfo->getPathname();
                $relative = ltrim(str_replace('\\', '/', substr($realPath, strlen($relativeBase))), '/');
                $entries[] = sprintf('%s|%d|%d', $relative, $fileInfo->getSize(), $fileInfo->getMTime());
            }
        }

        sort($entries);

        return $entries;
    }
}
