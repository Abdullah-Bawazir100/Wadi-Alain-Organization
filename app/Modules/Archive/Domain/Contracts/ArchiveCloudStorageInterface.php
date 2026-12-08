<?php

namespace App\Modules\Archive\Domain\Contracts;

use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use Illuminate\Http\UploadedFile;

interface ArchiveCloudStorageInterface
{
    public function rootFolder(): string;

    public function configuredRootFolder(): string;

    public function bucketName(): string;

    public function isCloudConfigured(): bool;

    /**
     * @param  list<string>  $ancestorNames
     */
    public function buildFolderS3Path(array $ancestorNames): string;

    /**
     * Ensure the root archive folder and the nested folder path exist on S3.
     *
     * @param  list<string>  $ancestorNames
     *
     * @throws ArchiveStorageException
     */
    public function ensureFolderOnCloud(array $ancestorNames): string;

    /**
     * @param  list<string>  $ancestorNames
     */
    public function generateFileStorageKey(array $ancestorNames, ?string $extension = null): string;

    /**
     * Store a temporary local copy of the uploaded file so a queued job can stream it safely after HTTP finishes.
     *
     * @throws ArchiveStorageException
     */
    public function stageUploadedFile(UploadedFile $file): string;

    /**
     * Stream a staged file onto AWS S3 at the target storage key.
     *
     * @throws ArchiveStorageException
     */
    public function uploadStagedFileToCloud(string $stagedPath, string $targetStorageKey, ?string $mimeType = null): void;

    public function deleteStagedFile(string $stagedPath): void;

    /**
     * Relocate an object inside the cloud archive disk from old key to new key.
     *
     * @throws ArchiveStorageException
     */
    public function moveObjectOnCloud(string $fromStorageKey, string $toStorageKey): void;

    /**
     * Delete an empty/relocated folder prefix from the cloud archive disk.
     */
    public function deleteDirectoryOnCloud(string $s3DirectoryPath): void;

    public function temporaryViewUrl(string $storageKey): ?string;

    public function temporaryDownloadUrl(string $storageKey, string $originalName): ?string;
}
