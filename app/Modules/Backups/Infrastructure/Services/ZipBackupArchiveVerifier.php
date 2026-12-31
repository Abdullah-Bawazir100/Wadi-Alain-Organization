<?php

namespace App\Modules\Backups\Infrastructure\Services;

use App\Modules\Backups\Domain\Contracts\BackupArchiveVerifierInterface;
use App\Modules\Backups\Domain\Exceptions\BackupCorruptedException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class ZipBackupArchiveVerifier implements BackupArchiveVerifierInterface
{
    public function verify(string $disk, string $path): void
    {
        $filesystem = Storage::disk($disk);

        if (! $filesystem->exists($path)) {
            throw new BackupCorruptedException('ملف النسخة الاحتياطية غير موجود على قرص التخزين.');
        }

        $size = (int) $filesystem->size($path);

        if ($size <= 0) {
            throw new BackupCorruptedException('حجم ملف النسخة الاحتياطية غير صالح (فارغ).');
        }

        $localPath = null;
        $isTempFile = false;

        try {
            $driver = (string) config("filesystems.disks.{$disk}.driver", '');

            if ($driver === 'local') {
                $localPath = $filesystem->path($path);
            } else {
                $localPath = $this->downloadToTempFile($disk, $path);
                $isTempFile = true;
            }

            $zip = new ZipArchive;
            $openResult = $zip->open($localPath, ZipArchive::CHECKCONS);

            if ($openResult !== true) {
                throw new BackupCorruptedException('فشل فحص سلامة ملف الـ ZIP (قد يكون الملف تالفاً أو ناقصاً).');
            }

            $hasValidSqlDump = false;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);

                if (! is_array($stat)) {
                    continue;
                }

                // Archives made on Windows use "\" between folder and file names
                $entryName = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
                $entrySize = (int) ($stat['size'] ?? 0);

                if (str_starts_with($entryName, 'db-dumps/') && str_ends_with(strtolower($entryName), '.sql') && $entrySize > 0) {
                    $hasValidSqlDump = true;
                    break;
                }
            }

            $zip->close();

            if (! $hasValidSqlDump) {
                throw new BackupCorruptedException('النسخة الاحتياطية لا تحتوي على ملف قاعدة بيانات SQL صالح.');
            }
        } finally {
            if ($isTempFile && $localPath !== null && is_file($localPath)) {
                @unlink($localPath);
            }
        }
    }

    private function downloadToTempFile(string $disk, string $path): string
    {
        $tempDir = (string) config('backup.temp_directory', storage_path('app/backup-temp'));

        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $tempPath = rtrim($tempDir, '/\\').DIRECTORY_SEPARATOR.'verify-'.Str::uuid()->toString().'.zip';
        $readStream = Storage::disk($disk)->readStream($path);

        if (! is_resource($readStream)) {
            throw new BackupCorruptedException('تعذّر قراءة ملف النسخة الاحتياطية للتحقق منه.');
        }

        $writeStream = fopen($tempPath, 'wb');

        if (! is_resource($writeStream)) {
            fclose($readStream);
            throw new BackupCorruptedException('تعذّر إنشاء ملف مؤقت للتحقق من النسخة الاحتياطية.');
        }

        try {
            stream_copy_to_stream($readStream, $writeStream);
        } finally {
            fclose($readStream);
            fclose($writeStream);
        }

        return $tempPath;
    }
}
