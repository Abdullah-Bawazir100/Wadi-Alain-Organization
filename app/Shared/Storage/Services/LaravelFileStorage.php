<?php

namespace App\Shared\Storage\Services;

use App\Shared\Storage\Contracts\FileStorageInterface;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaravelFileStorage implements FileStorageInterface
{
    public function __construct(
        private readonly ?string $disk = null,
    ) {}

    public function store(UploadedFile $file, string $directory): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: ($file->extension() ?? ''));
        $fileName = $extension !== ''
            ? Str::uuid()->toString().'.'.$extension
            : Str::uuid()->toString();

        $mimeType = $file->getMimeType();
        $options = is_string($mimeType) && $mimeType !== '' && $mimeType !== 'application/octet-stream'
            ? ['ContentType' => $mimeType]
            : [];

        $storedPath = $this->filesystem()->putFileAs(
            trim($directory, '/'),
            $file,
            $fileName,
            $options
        );

        if (! is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('تعذر حفظ الملف في وحدة التخزين.');
        }

        return $storedPath;
    }

    public function delete(string $path): bool
    {
        if (! $this->exists($path)) {
            return false;
        }

        return $this->filesystem()->delete($path);
    }

    public function exists(string $path): bool
    {
        return $this->filesystem()->exists($path);
    }

    public function serve(string $path, ?string $filename = null, bool $download = false): StreamedResponse
    {
        $resolvedName = $this->resolveDownloadName($path, $filename);

        if ($download) {
            return $this->filesystem()->download($path, $resolvedName);
        }

        return $this->filesystem()->response($path, $resolvedName, [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    private function filesystem(): FilesystemAdapter
    {
        $diskName = $this->disk ?? (string) config('filesystems.attachments_disk', config('filesystems.default', 'local'));

        /** @var FilesystemAdapter $adapter */
        $adapter = Storage::disk($diskName);

        return $adapter;
    }

    private function resolveDownloadName(string $path, ?string $filename): ?string
    {
        if ($filename === null || trim($filename) === '') {
            return basename($path);
        }

        $cleanName = str_replace(['/', '\\', '"', '%'], '-', trim($filename));
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        if ($extension !== '' && ! str_ends_with(strtolower($cleanName), '.'.strtolower($extension))) {
            $cleanName .= '.'.$extension;
        }

        return $cleanName;
    }
}
