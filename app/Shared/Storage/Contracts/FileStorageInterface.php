<?php

namespace App\Shared\Storage\Contracts;

use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

interface FileStorageInterface
{
    public function store(UploadedFile $file, string $directory): string;

    public function delete(string $path): bool;

    public function exists(string $path): bool;

    public function serve(string $path, ?string $filename = null, bool $download = false): StreamedResponse;
}
