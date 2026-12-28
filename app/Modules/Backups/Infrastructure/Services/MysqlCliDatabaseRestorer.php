<?php

namespace App\Modules\Backups\Infrastructure\Services;

use App\Modules\Backups\Domain\Contracts\DatabaseRestorerInterface;
use App\Modules\Backups\Domain\Exceptions\BackupFailedException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

class MysqlCliDatabaseRestorer implements DatabaseRestorerInterface
{
    public function restore(string $sqlFilePath): void
    {
        if (! is_file($sqlFilePath) || ! is_readable($sqlFilePath) || filesize($sqlFilePath) === 0) {
            throw new BackupFailedException('ملف قاعدة البيانات المطلوب استعادته غير موجود أو فارغ.');
        }

        $connectionName = (string) config('database.default', 'mysql');
        $connection = config("database.connections.{$connectionName}");

        if (! is_array($connection)) {
            throw new BackupFailedException('إعدادات الاتصال بقاعدة البيانات غير صالحة للاستعادة.');
        }

        $driver = strtolower((string) ($connection['driver'] ?? ''));

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new BackupFailedException("الاستعادة التلقائية غير مدعومة لنوع الاتصال الحالي ({$driver}).");
        }

        $database = (string) ($connection['database'] ?? '');
        $username = (string) ($connection['username'] ?? '');
        $password = (string) ($connection['password'] ?? '');
        $host = (string) ($connection['host'] ?? '127.0.0.1');
        $port = (int) ($connection['port'] ?? 3306);
        $socket = (string) ($connection['unix_socket'] ?? '');
        $charset = (string) ($connection['charset'] ?? 'utf8mb4');

        if ($database === '' || $username === '' || ($socket === '' && $host === '')) {
            throw new BackupFailedException('بيانات الاتصال بقاعدة البيانات غير مكتملة لإتمام الاستعادة.');
        }

        $binary = $this->resolveBinary();
        $credentialsFile = $this->createCredentialsFile(
            username: $username,
            password: $password,
            host: $host,
            port: $port,
            socket: $socket,
        );
        $sqlStream = fopen($sqlFilePath, 'rb');

        if (! is_resource($sqlStream)) {
            $this->deleteFileSilently($credentialsFile);
            throw new BackupFailedException('تعذّر قراءة ملف SQL الخاص بالنسخة الاحتياطية.');
        }

        $timeout = max(60, (int) config('backup.restore_timeout_seconds', 600));
        $command = $this->buildCommand(
            binary: $binary,
            credentialsFile: $credentialsFile,
            database: $database,
            charset: $charset,
        );

        try {
            $process = new Process($command, null, null, $sqlStream, $timeout);
            $process->run();

            if (! $process->isSuccessful()) {
                Log::error('Database CLI restore failed.', [
                    'connection' => $connectionName,
                    'exit_code' => $process->getExitCode(),
                    'error_output' => mb_substr(trim($process->getErrorOutput()), 0, 2000),
                ]);

                throw new BackupFailedException('تعذّر استيراد ملف قاعدة البيانات من النسخة الاحتياطية.');
            }
        } catch (BackupFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Database CLI restore threw an exception.', [
                'connection' => $connectionName,
                'error' => $exception->getMessage(),
            ]);

            throw new BackupFailedException('حدث خطأ غير متوقع أثناء استعادة قاعدة البيانات.');
        } finally {
            fclose($sqlStream);
            $this->deleteFileSilently($credentialsFile);
        }
    }

    /**
     * @return list<string>
     */
    private function buildCommand(
        string $binary,
        string $credentialsFile,
        string $database,
        string $charset,
    ): array {
        $command = [
            $binary,
            "--defaults-extra-file={$credentialsFile}",
        ];

        if ($charset !== '') {
            $command[] = "--default-character-set={$charset}";
        }

        if ((bool) config('backup.restore_skip_ssl', false)) {
            $command[] = $this->resolveSkipSslFlag($binary);
        }

        $command[] = $database;

        return $command;
    }

    private function resolveBinary(): string
    {
        $configured = trim((string) config('backup.restore_binary_path', ''));

        if ($configured !== '') {
            if (is_file($configured)) {
                return $configured;
            }

            $dir = rtrim($configured, '/\\');

            foreach (['mariadb', 'mysql'] as $candidate) {
                $path = $dir.DIRECTORY_SEPARATOR.$candidate;

                if (is_file($path)) {
                    return $path;
                }
            }

            return $dir.DIRECTORY_SEPARATOR.'mysql';
        }

        $finder = new ExecutableFinder;

        return $finder->find('mariadb')
            ?? $finder->find('mysql')
            ?? 'mysql';
    }

    private function resolveSkipSslFlag(string $binary): string
    {
        $resolved = realpath($binary);
        $target = strtolower(basename($resolved !== false ? $resolved : $binary));

        return str_contains($target, 'mariadb')
            ? '--skip-ssl-verify-server-cert'
            : '--ssl-mode=DISABLED';
    }

    private function createCredentialsFile(
        string $username,
        string $password,
        string $host,
        int $port,
        string $socket,
    ): string {
        $tempPath = tempnam(sys_get_temp_dir(), 'db-restore-');

        if ($tempPath === false) {
            throw new BackupFailedException('تعذّر إنشاء ملف الإعدادات المؤقت للاستعادة.');
        }

        $lines = [
            '[client]',
            "user = '".$this->escapeOptionValue($username)."'",
            "password = '".$this->escapeOptionValue($password)."'",
        ];

        if ($socket !== '') {
            $lines[] = "socket = '".$this->escapeOptionValue($socket)."'";
        } else {
            $lines[] = "host = '".$this->escapeOptionValue($host)."'";
            $lines[] = "port = '{$port}'";
        }

        $written = file_put_contents($tempPath, implode(PHP_EOL, $lines).PHP_EOL, LOCK_EX);

        if ($written === false) {
            $this->deleteFileSilently($tempPath);
            throw new BackupFailedException('تعذّر كتابة بيانات الاتصال المؤقتة للاستعادة.');
        }

        @chmod($tempPath, 0600);

        return $tempPath;
    }

    private function escapeOptionValue(string $value): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
    }

    private function deleteFileSilently(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
