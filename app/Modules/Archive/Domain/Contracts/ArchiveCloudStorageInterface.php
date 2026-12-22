<?php

namespace App\Modules\Archive\Domain\Contracts;

use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;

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
     * Generate an immutable, date-partitioned S3 object key decoupled from folder names/hierarchy.
     *
     * @param  list<string>  $ancestorNames
     */
    public function generateFileStorageKey(array $ancestorNames, ?string $extension = null): string;

    /**
     * Derive the companion private WebP thumbnail key (immutable path for `objects/` keys,
     * legacy `<folder>/thumbnails/<stem>.webp` for older keys).
     */
    public function generateThumbnailStorageKey(string $originalStorageKey): string;

    /**
     * Generate a pre-signed PUT URL for uploading a file directly to AWS S3.
     *
     * @return array{
     *     url: string,
     *     headers: array<string, string>,
     *     expires_in_seconds: int,
     *     expires_at: string
     * }
     *
     * @throws ArchiveStorageException
     */
    public function temporaryUploadUrl(string $storageKey, ?string $mimeType = null): array;

    public function existsOnCloud(string $storageKey): bool;

    /**
     * Inspect existence, byte size, and MIME type for one or more cloud objects
     * in a single metadata pass per key (executed concurrently on AWS S3).
     *
     * @param  list<string>  $storageKeys
     * @return array<string, array{exists: bool, size: int, mime_type: string|null}>
     *
     * @throws ArchiveStorageException
     */
    public function inspectCloudObjects(array $storageKeys): array;

    /**
     * @throws ArchiveStorageException
     */
    public function cloudObjectSize(string $storageKey): int;

    public function cloudObjectMimeType(string $storageKey): ?string;

    /**
     * Relocate an object inside the cloud archive disk from old key to new key.
     *
     * @throws ArchiveStorageException
     */
    public function moveObjectOnCloud(string $fromStorageKey, string $toStorageKey): void;

    /**
     * Delete a single object from the cloud archive disk (used when permanently purging from Recycle Bin).
     *
     * @throws ArchiveStorageException
     */
    public function deleteObjectOnCloud(string $storageKey): void;

    /**
     * Delete multiple objects from the cloud archive disk.
     *
     * @param  list<string>  $storageKeys
     *
     * @throws ArchiveStorageException
     */
    public function deleteObjectsOnCloud(array $storageKeys): void;

    /**
     * Delete an empty/relocated folder prefix from the cloud archive disk.
     */
    public function deleteDirectoryOnCloud(string $s3DirectoryPath): void;

    public function getObjectContents(string $storageKey): ?string;

    /**
     * @throws ArchiveStorageException
     */
    public function putObjectContents(string $storageKey, string $contents, string $mimeType = 'image/webp'): void;

    public function temporaryViewUrl(string $storageKey, ?string $responseMimeType = null, ?int $ttlMinutes = null): ?string;

    public function temporaryDownloadUrl(string $storageKey, string $originalName, ?int $ttlMinutes = null): ?string;
}
