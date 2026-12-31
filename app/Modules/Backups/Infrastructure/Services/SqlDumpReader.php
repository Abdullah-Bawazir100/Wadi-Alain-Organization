<?php

namespace App\Modules\Backups\Infrastructure\Services;

use App\Modules\Backups\Domain\Exceptions\BackupCorruptedException;
use Generator;

/**
 * Streams the statements of a dump made by PdoMySqlDumper or mysqldump. Both escape line
 * breaks inside values, so a line ending with ";" always ends a statement.
 */
class SqlDumpReader
{
    /**
     * @return Generator<int, string>
     *
     * @throws BackupCorruptedException
     */
    public function statements(string $path): Generator
    {
        $handle = @fopen($path, 'rb');

        if (! is_resource($handle)) {
            throw new BackupCorruptedException('تعذّر قراءة ملف SQL الخاص بالنسخة الاحتياطية.');
        }

        $statement = '';

        try {
            while (($line = fgets($handle)) !== false) {
                if ($statement === '') {
                    $trimmed = trim($line);

                    if ($trimmed === '' || $trimmed === '--' || str_starts_with($trimmed, '-- ')) {
                        continue;
                    }

                    // MariaDB's "sandbox mode" marker is for its command-line client only
                    if (str_starts_with($trimmed, '/*M!999999')) {
                        continue;
                    }

                    if (stripos($trimmed, 'DELIMITER ') === 0) {
                        throw new BackupCorruptedException('يحتوي ملف SQL على مشغّلات أو إجراءات لا يدعمها محرك PDO.');
                    }
                }

                $statement .= $line;

                if (str_ends_with(rtrim($line), ';')) {
                    yield rtrim($statement);
                    $statement = '';
                }
            }
        } finally {
            fclose($handle);
        }

        if (trim($statement) !== '') {
            throw new BackupCorruptedException('ملف SQL داخل النسخة الاحتياطية غير مكتمل.');
        }
    }

    /**
     * Read the whole file once, so a damaged dump is rejected before the database is touched.
     *
     * @throws BackupCorruptedException
     */
    public function assertComplete(string $path): void
    {
        $hasTable = false;

        foreach ($this->statements($path) as $statement) {
            $hasTable = $hasTable || stripos($statement, 'CREATE TABLE') === 0;
        }

        if (! $hasTable) {
            throw new BackupCorruptedException('ملف SQL داخل النسخة الاحتياطية لا يحتوي على جداول.');
        }
    }
}
