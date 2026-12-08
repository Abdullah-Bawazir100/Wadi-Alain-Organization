<?php

namespace App\Modules\Archive\Infrastructure\Storage;

use App\Models\Folder;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Throwable;

class S3ArchiveCloudStorage implements ArchiveCloudStorageInterface
{
    private const STAGING_DIRECTORY = 'archive-staging';

    public function rootFolder(): string
    {
        try {
            if (function_exists('app') && app()->bound('db')) {
                $roots = Folder::query()
                    ->whereNull('parent_id')
                    ->orderBy('id')
                    ->limit(2)
                    ->pluck('name');

                if ($roots->count() === 1) {
                    $sanitizedDb = $this->sanitizeSegment((string) $roots->first());

                    if ($sanitizedDb !== '') {
                        return $sanitizedDb;
                    }
                }
            }
        } catch (Throwable) {
            // Fallback to configured root folder name when database is unavailable
        }

        return $this->configuredRootFolder();
    }

    public function configuredRootFolder(): string
    {
        $configured = (string) config('filesystems.archive_root_folder', 'wadi-alain-archive');
        $sanitized = $this->sanitizeSegment($configured);

        return $sanitized !== '' ? $sanitized : 'wadi-alain-archive';
    }

    public function bucketName(): string
    {
        $diskName = $this->archiveDiskName();
        $bucket = config("filesystems.disks.{$diskName}.bucket");

        return is_string($bucket) && trim($bucket) !== '' ? trim($bucket) : $diskName;
    }

    public function isCloudConfigured(): bool
    {
        $diskName = $this->archiveDiskName();
        $diskConfig = (array) config("filesystems.disks.{$diskName}", []);
        $driver = (string) ($diskConfig['driver'] ?? '');

        if ($driver !== 's3') {
            return true;
        }

        $hasKey = is_string($diskConfig['key'] ?? null) && trim($diskConfig['key']) !== '';
        $hasBucket = is_string($diskConfig['bucket'] ?? null) && trim($diskConfig['bucket']) !== '';
        $hasRegion = is_string($diskConfig['region'] ?? null) && trim($diskConfig['region']) !== '';

        if ($hasKey && $hasBucket && $hasRegion) {
            return true;
        }

        try {
            return ! $this->archiveDisk()->getAdapter() instanceof AwsS3V3Adapter;
        } catch (Throwable) {
            return false;
        }
    }

    public function buildFolderS3Path(array $ancestorNames): string
    {
        $root = $this->rootFolder();
        $segments = [];

        foreach ($ancestorNames as $name) {
            $clean = $this->sanitizeSegment($name);

            if ($clean !== '') {
                $segments[] = $clean;
            }
        }

        if ($segments === [] || mb_strtolower($segments[0]) !== mb_strtolower($root)) {
            array_unshift($segments, $root);
        }

        return implode('/', $segments);
    }

    public function ensureFolderOnCloud(array $ancestorNames): string
    {
        $root = $this->rootFolder();
        $fullPath = $this->buildFolderS3Path($ancestorNames);

        try {
            $disk = $this->archiveDisk();

            if (! $disk->makeDirectory($root)) {
                throw new ArchiveStorageException('تعذر إنشاء المجلد الأب الرئيسي للأرشيف على AWS S3.');
            }

            if ($fullPath !== $root && ! $disk->makeDirectory($fullPath)) {
                throw new ArchiveStorageException('تعذر إنشاء مجلد الأرشيف على AWS S3.');
            }

            return $fullPath;
        } catch (ArchiveStorageException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Failed to create archive folder on cloud storage.', [
                'path' => $fullPath,
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(previous: $exception);
        }
    }

    public function generateFileStorageKey(array $ancestorNames, ?string $extension = null): string
    {
        $folderPath = $this->buildFolderS3Path($ancestorNames);
        $cleanExt = $extension !== null ? ltrim(strtolower(trim($extension)), '.') : '';
        $filename = $cleanExt !== ''
            ? Str::uuid()->toString().'.'.$cleanExt
            : Str::uuid()->toString();

        return "{$folderPath}/{$filename}";
    }

    public function stageUploadedFile(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: ($file->extension() ?? ''));
        $fileName = $extension !== ''
            ? Str::uuid()->toString().'.'.$extension
            : Str::uuid()->toString();

        try {
            $stored = $this->stagingDisk()->putFileAs(self::STAGING_DIRECTORY, $file, $fileName);

            if (! is_string($stored) || $stored === '') {
                throw new ArchiveStorageException('تعذر تجهيز الملف المؤقت قبل رفعه إلى الأرشيف السحابي.');
            }

            return $stored;
        } catch (ArchiveStorageException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Failed to stage archive uploaded file.', [
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(
                message: 'تعذر تجهيز الملف المؤقت قبل رفعه إلى الأرشيف السحابي.',
                previous: $exception,
            );
        }
    }

    public function uploadStagedFileToCloud(string $stagedPath, string $targetStorageKey, ?string $mimeType = null): void
    {
        $stream = null;

        try {
            $stagingDisk = $this->stagingDisk();

            if (! $stagingDisk->exists($stagedPath)) {
                throw new ArchiveStorageException('الملف المؤقت المجهز للرفع غير موجود.');
            }

            $stream = $stagingDisk->readStream($stagedPath);

            if (! is_resource($stream)) {
                throw new ArchiveStorageException('تعذر فتح دفق قراءة الملف المؤقت لرفعه إلى AWS S3.');
            }

            $options = array_filter([
                'ContentType' => $mimeType,
            ], static fn (?string $val): bool => $val !== null && $val !== '');

            $this->archiveDisk()->getDriver()->writeStream($targetStorageKey, $stream, $options);
        } catch (ArchiveStorageException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Failed to stream staged archive file to S3.', [
                'staged_path' => $stagedPath,
                'target_storage_key' => $targetStorageKey,
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(previous: $exception);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function deleteStagedFile(string $stagedPath): void
    {
        try {
            $stagingDisk = $this->stagingDisk();

            if ($stagingDisk->exists($stagedPath)) {
                $stagingDisk->delete($stagedPath);
            }
        } catch (Throwable $exception) {
            Log::warning('Failed to clean up staged archive file.', [
                'staged_path' => $stagedPath,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function moveObjectOnCloud(string $fromStorageKey, string $toStorageKey): void
    {
        if ($fromStorageKey === $toStorageKey) {
            return;
        }

        try {
            $disk = $this->archiveDisk();

            if (! $disk->exists($fromStorageKey)) {
                return;
            }

            if (! $disk->move($fromStorageKey, $toStorageKey)) {
                throw new ArchiveStorageException('تعذر نقل الملف إلى المسار الجديد على AWS S3.');
            }
        } catch (ArchiveStorageException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Failed to move archive object on S3.', [
                'from' => $fromStorageKey,
                'to' => $toStorageKey,
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(
                message: 'تعذر نقل محتويات المجلد على AWS S3.',
                previous: $exception,
            );
        }
    }

    public function deleteDirectoryOnCloud(string $s3DirectoryPath): void
    {
        $root = $this->rootFolder();
        $trimmed = trim($s3DirectoryPath, '/');

        if ($trimmed === '' || mb_strtolower($trimmed) === mb_strtolower($root)) {
            return;
        }

        try {
            $disk = $this->archiveDisk();
            $disk->deleteDirectory($trimmed);
            $disk->delete($trimmed.'/');
        } catch (Throwable $exception) {
            Log::error('Failed to delete old archive folder prefix on S3.', [
                'path' => $trimmed,
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(
                message: 'تعذر حذف مسار المجلد القديم من AWS S3 (تحقق من صلاحية s3:DeleteObject): '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    public function temporaryViewUrl(string $storageKey): ?string
    {
        try {
            return $this->archiveDisk()->temporaryUrl(
                $storageKey,
                now()->addMinutes($this->signedUrlTtlMinutes())
            );
        } catch (Throwable) {
            return null;
        }
    }

    public function temporaryDownloadUrl(string $storageKey, string $originalName): ?string
    {
        $safeAscii = Str::ascii($originalName) ?: 'download';
        $safeAscii = str_replace(['"', '\\', '/'], '_', $safeAscii);
        $disposition = sprintf(
            "attachment; filename=\"%s\"; filename*=UTF-8''%s",
            $safeAscii,
            rawurlencode($originalName)
        );

        try {
            return $this->archiveDisk()->temporaryUrl(
                $storageKey,
                now()->addMinutes($this->signedUrlTtlMinutes()),
                ['ResponseContentDisposition' => $disposition]
            );
        } catch (Throwable) {
            return null;
        }
    }

    private function archiveDiskName(): string
    {
        return (string) config('filesystems.archive_disk', 's3');
    }

    private function archiveDisk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($this->archiveDiskName());

        return $disk;
    }

    private function stagingDisk(): FilesystemAdapter
    {
        $diskName = (string) config('filesystems.archive_staging_disk', 'local');

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($diskName);

        return $disk;
    }

    private function signedUrlTtlMinutes(): int
    {
        return max(1, (int) config('filesystems.archive_signed_url_ttl_minutes', 30));
    }

    private function sanitizeSegment(string $segment): string
    {
        $cleaned = str_replace(['/', '\\', '..'], '-', trim($segment));
        $cleaned = preg_replace('/\s+/u', '-', $cleaned) ?? $cleaned;

        return trim($cleaned, '-. ');
    }
}
