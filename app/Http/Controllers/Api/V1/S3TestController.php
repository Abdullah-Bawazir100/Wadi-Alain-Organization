<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Shared\Traits\ApiResponseTrait;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FileAttributes;
use League\Flysystem\StorageAttributes;
use Throwable;

class S3TestController extends Controller
{
    use ApiResponseTrait;

    private const DEFAULT_FOLDER = 's3-test';

    private const SIGNED_URL_TTL_MINUTES = 30;

    public function upload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'folder' => ['sometimes', 'nullable', 'string', 'max:120'],
        ], [
            'file.required' => 'يرجى اختيار ملف لرفعه إلى S3.',
            'file.file' => 'القيمة المرسلة يجب أن تكون ملفاً صالحاً.',
            'file.max' => 'حجم الملف يجب ألا يتجاوز 20 ميجابايت.',
            'folder.string' => 'اسم المجلد يجب أن يكون نصاً.',
            'folder.max' => 'اسم المجلد يجب ألا يتجاوز 120 حرفاً.',
        ]);

        /** @var UploadedFile $file */
        $file = $validated['file'];
        $folder = $this->sanitizeFolder($validated['folder'] ?? self::DEFAULT_FOLDER);

        $originalName = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());
        $safeBase = Str::slug(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'file';
        $storedName = sprintf(
            '%s_%s_%s%s',
            now()->format('Ymd_His'),
            Str::lower(Str::random(6)),
            Str::limit($safeBase, 40, ''),
            $extension !== '' ? ".{$extension}" : ''
        );

        try {
            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk('s3');
            $storedPath = $disk->putFileAs($folder, $file, $storedName);

            if ($storedPath === false) {
                return $this->error(
                    message: 'تعذر رفع الملف إلى AWS S3. تحقق من إعدادات الـ Bucket وصلاحيات IAM.',
                    statusCode: 502
                );
            }

            $sizeBytes = (int) ($file->getSize() ?: 0);
            $user = $request->user();

            return $this->success(
                data: [
                    'disk' => 's3',
                    'bucket' => config('filesystems.disks.s3.bucket'),
                    'region' => config('filesystems.disks.s3.region'),
                    'path' => $storedPath,
                    'original_name' => $originalName,
                    'mime_type' => $file->getClientMimeType(),
                    'size_bytes' => $sizeBytes,
                    'size_human' => $this->formatBytes($sizeBytes),
                    'url' => $this->safeUrl($disk, $storedPath),
                    'temporary_url' => $this->safeTemporaryUrl($disk, $storedPath),
                    'temporary_url_expires_in_minutes' => self::SIGNED_URL_TTL_MINUTES,
                    'uploaded_by' => $user !== null ? [
                        'id' => $user->id,
                        'name' => $user->name,
                    ] : null,
                ],
                message: 'تم رفع الملف إلى AWS S3 بنجاح.',
                statusCode: 201
            );
        } catch (Throwable $exception) {
            return $this->error(
                message: 'فشل الاتصال أو الرفع إلى AWS S3: '.$exception->getMessage(),
                errors: [
                    'code' => 'S3_UPLOAD_FAILED',
                    'exception' => class_basename($exception),
                ],
                statusCode: 502
            );
        }
    }

    public function index(Request $request): JsonResponse
    {
        $listAll = filter_var($request->query('all', false), FILTER_VALIDATE_BOOLEAN);
        $rawFolder = $request->query('folder');

        $folder = ($listAll || $rawFolder === '/' || $rawFolder === '')
            ? ''
            : $this->sanitizeFolder(is_string($rawFolder) ? $rawFolder : self::DEFAULT_FOLDER);

        try {
            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk('s3');
            $listing = $disk->getDriver()->listContents($folder, true);

            $files = [];

            /** @var StorageAttributes $item */
            foreach ($listing as $item) {
                if (! $item->isFile()) {
                    continue;
                }

                /** @var FileAttributes $item */
                $path = $item->path();
                $sizeBytes = (int) ($item->fileSize() ?? 0);
                $lastModified = $item->lastModified();

                $files[] = [
                    'path' => $path,
                    'name' => basename($path),
                    'size_bytes' => $sizeBytes,
                    'size_human' => $this->formatBytes($sizeBytes),
                    'last_modified' => $lastModified !== null
                        ? CarbonImmutable::createFromTimestamp($lastModified)->toISOString()
                        : null,
                    'url' => $this->safeUrl($disk, $path),
                    'temporary_url' => $this->safeTemporaryUrl($disk, $path),
                ];
            }

            usort(
                $files,
                static fn (array $a, array $b): int => strcmp((string) ($b['last_modified'] ?? ''), (string) ($a['last_modified'] ?? ''))
            );

            return $this->success(
                data: [
                    'disk' => 's3',
                    'bucket' => config('filesystems.disks.s3.bucket'),
                    'region' => config('filesystems.disks.s3.region'),
                    'folder' => $folder !== '' ? $folder : '/',
                    'count' => count($files),
                    'files' => $files,
                ],
                message: 'تم جلب الملفات من AWS S3 بنجاح.'
            );
        } catch (Throwable $exception) {
            return $this->error(
                message: 'فشل جلب الملفات من AWS S3: '.$exception->getMessage(),
                errors: [
                    'code' => 'S3_LIST_FAILED',
                    'exception' => class_basename($exception),
                ],
                statusCode: 502
            );
        }
    }

    private function sanitizeFolder(?string $folder): string
    {
        $cleaned = str_replace('\\', '/', trim((string) $folder));
        $segments = array_values(array_filter(
            explode('/', $cleaned),
            static fn (string $segment): bool => $segment !== '' && $segment !== '.' && $segment !== '..'
        ));

        return $segments !== [] ? implode('/', $segments) : self::DEFAULT_FOLDER;
    }

    private function safeUrl(Filesystem $disk, string $path): ?string
    {
        if (! $disk instanceof FilesystemAdapter) {
            return null;
        }

        try {
            return $disk->url($path);
        } catch (Throwable) {
            return null;
        }
    }

    private function safeTemporaryUrl(Filesystem $disk, string $path): ?string
    {
        if (! $disk instanceof FilesystemAdapter) {
            return null;
        }

        try {
            return $disk->temporaryUrl($path, now()->addMinutes(self::SIGNED_URL_TTL_MINUTES));
        } catch (Throwable) {
            return null;
        }
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1048576) {
            return round($bytes / 1024, 2).' KB';
        }

        return round($bytes / 1048576, 2).' MB';
    }
}
