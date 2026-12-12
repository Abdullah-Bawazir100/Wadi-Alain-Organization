<?php

namespace App\Modules\Archive\Infrastructure\Storage;

use App\Models\Folder;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Throwable;

class S3ArchiveCloudStorage implements ArchiveCloudStorageInterface
{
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

    public function generateThumbnailStorageKey(string $originalStorageKey): string
    {
        $normalized = ltrim(trim($originalStorageKey), '/');
        $lastSlash = strrpos($normalized, '/');
        $directory = $lastSlash !== false ? substr($normalized, 0, $lastSlash) : '';
        $basename = $lastSlash !== false ? substr($normalized, $lastSlash + 1) : $normalized;
        $stem = (string) pathinfo($basename, PATHINFO_FILENAME);

        if ($stem === '') {
            $stem = Str::uuid()->toString();
        }

        return $directory !== ''
            ? "{$directory}/thumbnails/{$stem}.webp"
            : "thumbnails/{$stem}.webp";
    }

    public function temporaryUploadUrl(string $storageKey, ?string $mimeType = null): array
    {
        $ttlMinutes = $this->uploadUrlTtlMinutes();
        $expiresAt = now()->addMinutes($ttlMinutes);
        $expiresInSeconds = $ttlMinutes * 60;
        $cleanMime = $mimeType !== null && trim($mimeType) !== '' ? trim($mimeType) : null;
        $options = $cleanMime !== null ? ['ContentType' => $cleanMime] : [];

        try {
            $disk = $this->archiveDisk();

            if (! ($disk->getAdapter() instanceof AwsS3V3Adapter) && ! $disk->providesTemporaryUploadUrls()) {
                // Allow Storage::fake('s3') (LocalFilesystemAdapter) in test suites to produce deterministic upload URLs
                return [
                    'url' => 'https://s3.fake.local/'.$this->bucketName().'/'.ltrim($storageKey, '/').'?X-Amz-Signature=fake',
                    'headers' => $cleanMime !== null ? ['Content-Type' => $cleanMime] : [],
                    'expires_in_seconds' => $expiresInSeconds,
                    'expires_at' => $expiresAt->toISOString(),
                ];
            }

            /** @var array{url: string, headers: array<string, mixed>} $presigned */
            $presigned = $disk->temporaryUploadUrl($storageKey, $expiresAt, $options);
            $headers = $this->normalizeSignedHeaders((array) ($presigned['headers'] ?? []));

            if ($cleanMime !== null && ! array_key_exists('Content-Type', $headers)) {
                $headers['Content-Type'] = $cleanMime;
            }

            return [
                'url' => (string) $presigned['url'],
                'headers' => $headers,
                'expires_in_seconds' => $expiresInSeconds,
                'expires_at' => $expiresAt->toISOString(),
            ];
        } catch (ArchiveStorageException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Failed to generate pre-signed upload URL on S3.', [
                'storage_key' => $storageKey,
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(
                message: 'تعذر إنشاء رابط الرفع المؤقت إلى AWS S3.',
                previous: $exception,
            );
        }
    }

    public function existsOnCloud(string $storageKey): bool
    {
        try {
            return $this->archiveDisk()->exists($storageKey);
        } catch (Throwable $exception) {
            Log::error('Failed to verify archive object existence on S3.', [
                'storage_key' => $storageKey,
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(previous: $exception);
        }
    }

    public function cloudObjectSize(string $storageKey): int
    {
        try {
            return (int) $this->archiveDisk()->size($storageKey);
        } catch (Throwable $exception) {
            Log::error('Failed to read archive object size on S3.', [
                'storage_key' => $storageKey,
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(
                message: 'تعذر التحقق من حجم الملف على AWS S3.',
                previous: $exception,
            );
        }
    }

    public function cloudObjectMimeType(string $storageKey): ?string
    {
        try {
            $mime = $this->archiveDisk()->mimeType($storageKey);

            return is_string($mime) && trim($mime) !== '' ? trim($mime) : null;
        } catch (Throwable) {
            return null;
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

    public function deleteObjectOnCloud(string $storageKey): void
    {
        $trimmed = ltrim(trim($storageKey), '/');

        if ($trimmed === '' || $this->isProtectedRootPrefix($trimmed)) {
            return;
        }

        try {
            $disk = $this->archiveDisk();

            if ($disk->exists($trimmed)) {
                $disk->delete($trimmed);
            }
        } catch (Throwable $exception) {
            Log::error('Failed to delete archive object on S3.', [
                'storage_key' => $trimmed,
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(
                message: 'تعذر حذف الملف من AWS S3: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    public function deleteObjectsOnCloud(array $storageKeys): void
    {
        $keysToDelete = array_values(array_unique(array_filter(
            array_map(static fn (string $k): string => ltrim(trim($k), '/'), $storageKeys),
            fn (string $k): bool => $k !== '' && ! $this->isProtectedRootPrefix($k)
        )));

        if ($keysToDelete === []) {
            return;
        }

        try {
            $this->archiveDisk()->delete($keysToDelete);
        } catch (Throwable $exception) {
            Log::error('Failed to delete archive objects batch on S3.', [
                'count' => count($keysToDelete),
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(
                message: 'تعذر حذف الملفات من AWS S3: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    public function deleteDirectoryOnCloud(string $s3DirectoryPath): void
    {
        $trimmed = trim($s3DirectoryPath, '/');

        if ($trimmed === '' || $this->isProtectedRootPrefix($trimmed)) {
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

    private function isProtectedRootPrefix(string $trimmedPath): bool
    {
        return mb_strtolower($trimmedPath) === mb_strtolower($this->rootFolder());
    }

    public function getObjectContents(string $storageKey): ?string
    {
        try {
            $contents = $this->archiveDisk()->get($storageKey);

            return is_string($contents) ? $contents : null;
        } catch (Throwable $exception) {
            Log::warning('Failed to read archive object contents from S3.', [
                'storage_key' => $storageKey,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    public function putObjectContents(string $storageKey, string $contents, string $mimeType = 'image/webp'): void
    {
        try {
            $written = $this->archiveDisk()->put($storageKey, $contents, [
                'ContentType' => $mimeType,
                'CacheControl' => 'private, max-age=31536000',
            ]);

            if (! $written) {
                throw new ArchiveStorageException('تعذر حفظ النسخة المصغرة على AWS S3.');
            }
        } catch (ArchiveStorageException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Failed to write archive object to S3.', [
                'storage_key' => $storageKey,
                'error' => $exception->getMessage(),
            ]);

            throw new ArchiveStorageException(
                message: 'تعذر حفظ النسخة المصغرة على AWS S3.',
                previous: $exception,
            );
        }
    }

    public function temporaryViewUrl(string $storageKey, ?string $responseMimeType = null, ?int $ttlMinutes = null): ?string
    {
        $options = [
            'ResponseCacheControl' => 'private, max-age=1800',
        ];

        $cleanMime = $responseMimeType !== null ? trim($responseMimeType) : '';

        if ($cleanMime !== '') {
            $options['ResponseContentType'] = $cleanMime;
            $options['ResponseContentDisposition'] = 'inline';
        }

        $effectiveTtl = $ttlMinutes !== null ? max(1, $ttlMinutes) : $this->signedUrlTtlMinutes();

        try {
            return $this->archiveDisk()->temporaryUrl(
                $storageKey,
                now()->addMinutes($effectiveTtl),
                $options
            );
        } catch (Throwable) {
            return null;
        }
    }

    public function temporaryDownloadUrl(string $storageKey, string $originalName, ?int $ttlMinutes = null): ?string
    {
        $safeAscii = Str::ascii($originalName) ?: 'download';
        $safeAscii = str_replace(['"', '\\', '/'], '_', $safeAscii);
        $disposition = sprintf(
            "attachment; filename=\"%s\"; filename*=UTF-8''%s",
            $safeAscii,
            rawurlencode($originalName)
        );
        $effectiveTtl = $ttlMinutes !== null ? max(1, $ttlMinutes) : $this->signedUrlTtlMinutes();

        try {
            return $this->archiveDisk()->temporaryUrl(
                $storageKey,
                now()->addMinutes($effectiveTtl),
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

    private function signedUrlTtlMinutes(): int
    {
        return max(1, (int) config('filesystems.archive_signed_url_ttl_minutes', 30));
    }

    private function uploadUrlTtlMinutes(): int
    {
        return max(1, (int) config('filesystems.archive_upload_url_ttl_minutes', 15));
    }

    /**
     * Strip unsafe browser headers like `Host` and flatten header arrays into strings.
     *
     * @param  array<string, mixed>  $rawHeaders
     * @return array<string, string>
     */
    private function normalizeSignedHeaders(array $rawHeaders): array
    {
        $normalized = [];

        foreach ($rawHeaders as $name => $value) {
            if (! is_string($name) || strtolower($name) === 'host') {
                continue;
            }

            $canonicalName = strtolower($name) === 'content-type' ? 'Content-Type' : $name;

            if (is_array($value)) {
                $first = reset($value);

                if (is_string($first) && $first !== '') {
                    $normalized[$canonicalName] = $first;
                }
            } elseif (is_string($value) && $value !== '') {
                $normalized[$canonicalName] = $value;
            }
        }

        return $normalized;
    }

    private function sanitizeSegment(string $segment): string
    {
        $cleaned = str_replace(['/', '\\', '..'], '-', trim($segment));
        $cleaned = preg_replace('/\s+/u', '-', $cleaned) ?? $cleaned;

        return trim($cleaned, '-. ');
    }
}
