<?php

namespace App\Modules\Backups\Infrastructure\Services;

use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use PDO;
use Spatie\DbDumper\Databases\MySql;
use Throwable;

/**
 * Writes a mysqldump-style SQL file through PDO, for hosts that forbid PHP from
 * starting external programs. Honours the include/exclude table lists only; the other
 * mysqldump options do not apply here.
 *
 * Every statement ends with ";" at the end of a line and no value contains a raw line
 * break, which is what SqlDumpReader (and mysqldump files) rely on.
 */
class PdoMySqlDumper extends MySql
{
    private const MAX_INSERT_BYTES = 524288;

    public function dumpToFile(string $dumpFile): void
    {
        if ($this->compressor !== null) {
            throw new BackupFailedException('ضغط ملف SQL غير مدعوم مع محرك PDO.');
        }

        PdoBackupConnection::extendTimeLimit((int) $this->timeout);

        $pdo = PdoBackupConnection::open();
        $handle = fopen($dumpFile, 'wb');

        if (! is_resource($handle)) {
            throw new BackupFailedException('تعذّر إنشاء ملف SQL المؤقت للنسخة الاحتياطية.');
        }

        try {
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

            $this->write($handle, implode("\n", [
                'SET NAMES utf8mb4;',
                "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO';",
                "SET SESSION time_zone = '+00:00';",
                'SET SESSION foreign_key_checks = 0;',
                'SET SESSION unique_checks = 0;',
                '',
            ]));

            foreach ($this->tablesToDump($pdo) as $table) {
                $this->dumpTable($pdo, $handle, $table);
            }

            $this->write($handle, "SET SESSION unique_checks = 1;\nSET SESSION foreign_key_checks = 1;\n");
            $pdo->exec('COMMIT');
        } catch (Throwable $exception) {
            // Release the snapshot's table locks now; the exception may keep $pdo alive
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable) {
                // Never mask the primary failure
            }

            fclose($handle);
            @unlink($dumpFile);

            throw $exception;
        }

        if (! fclose($handle)) {
            throw new BackupFailedException('تعذّر إكمال كتابة ملف SQL للنسخة الاحتياطية.');
        }
    }

    /**
     * @return list<string>
     */
    private function tablesToDump(PDO $pdo): array
    {
        $tables = [];
        $excluded = array_map('strtolower', $this->excludeTables);
        $included = array_map('strtolower', $this->includeTables);

        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$name, $type]) {
            $key = strtolower($name);

            if (in_array($key, $excluded, true) || ($included !== [] && ! in_array($key, $included, true))) {
                continue;
            }

            // Fail loudly instead of producing a backup that silently misses something
            if ($type !== 'BASE TABLE') {
                throw new BackupFailedException("محرك النسخ PDO لا يدعم نسخ العنصر ({$name}) من نوع {$type}.");
            }

            $tables[] = $name;
        }

        if ($tables === []) {
            throw new BackupFailedException('لا توجد جداول لنسخها في قاعدة البيانات.');
        }

        foreach ($pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC) as $trigger) {
            if (in_array($trigger['Table'], $tables, true)) {
                throw new BackupFailedException("محرك النسخ PDO لا يدعم نسخ المشغّلات (Triggers): {$trigger['Trigger']}.");
            }
        }

        return $tables;
    }

    /**
     * @param  resource  $handle
     */
    private function dumpTable(PDO $pdo, $handle, string $table): void
    {
        $quotedTable = $this->quoteName($table);
        $create = $pdo->query("SHOW CREATE TABLE {$quotedTable}")->fetch(PDO::FETCH_NUM)[1];

        $this->write($handle, "DROP TABLE IF EXISTS {$quotedTable};\n{$create};\n");

        $columns = [];
        $isBinary = [];
        $isBit = [];

        foreach ($pdo->query("SHOW COLUMNS FROM {$quotedTable}")->fetchAll(PDO::FETCH_ASSOC) as $column) {
            // Generated columns are recalculated by the server and reject explicit values.
            // MySQL also reports DEFAULT_GENERATED for ordinary columns; those are kept.
            if (preg_match('/\b(VIRTUAL|STORED|PERSISTENT)\b/i', (string) $column['Extra']) === 1) {
                continue;
            }

            $columns[] = $this->quoteName($column['Field']);
            $isBinary[] = preg_match(
                '/^(binary|varbinary|(tiny|medium|long)?blob|geometry|point|linestring|polygon|multi\w+|geomcollection|geometrycollection|vector)\b/i',
                (string) $column['Type']
            ) === 1;
            $isBit[] = stripos((string) $column['Type'], 'bit') === 0;
        }

        if ($columns === []) {
            return;
        }

        $columnList = implode(', ', $columns);
        $prefix = "INSERT INTO {$quotedTable} ({$columnList}) VALUES ";
        $buffer = '';

        // Unbuffered: rows are streamed, so memory use does not grow with the table size
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);

        try {
            $statement = $pdo->query("SELECT {$columnList} FROM {$quotedTable}");

            while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
                $values = [];

                foreach ($row as $index => $value) {
                    $values[] = match (true) {
                        $value === null => 'NULL',
                        // PDO returns BIT values as decimal numbers; quoted, they would be stored as text
                        $isBit[$index] && ctype_digit($value) => $value,
                        $isBinary[$index] => $value === '' ? "''" : '0x'.bin2hex($value),
                        default => $pdo->quote($value),
                    };
                }

                $tuple = '('.implode(',', $values).')';

                if ($buffer !== '' && strlen($buffer) + strlen($tuple) > self::MAX_INSERT_BYTES) {
                    $this->write($handle, $buffer.";\n");
                    $buffer = '';
                }

                $buffer .= ($buffer === '' ? $prefix : ',').$tuple;
            }

        } finally {
            if (isset($statement)) {
                $statement->closeCursor();
            }

            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }

        if ($buffer !== '') {
            $this->write($handle, $buffer.";\n");
        }
    }

    private function quoteName(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /**
     * @param  resource  $handle
     */
    private function write($handle, string $sql): void
    {
        // A short write means the disk or the hosting quota is full
        if (fwrite($handle, $sql) !== strlen($sql)) {
            throw new BackupFailedException('تعذّر كتابة ملف SQL للنسخة الاحتياطية (تحقق من المساحة المتاحة).');
        }
    }
}
