<?php

namespace App\Modules\SharedLinks\Application\Services;

use App\Models\File;
use App\Models\Folder;
use App\Models\SharedLink;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\SharedLinks\Domain\Contracts\ShareTokenGeneratorInterface;
use App\Modules\SharedLinks\Domain\Contracts\ShareUnlockTokenServiceInterface;
use App\Modules\SharedLinks\Domain\Enums\ShareResourceType;
use App\Modules\SharedLinks\Domain\Exceptions\SharedLinkExpiredException;
use App\Modules\SharedLinks\Domain\Exceptions\SharedLinkNotFoundException;
use App\Modules\SharedLinks\Domain\Exceptions\SharedLinkRevokedException;
use App\Modules\SharedLinks\Domain\Exceptions\ShareDownloadDisabledException;
use App\Modules\SharedLinks\Domain\Exceptions\SharedResourceUnavailableException;
use App\Modules\SharedLinks\Domain\Exceptions\ShareOutOfScopeException;
use App\Modules\SharedLinks\Domain\Exceptions\SharePasswordRequiredException;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;
use Illuminate\Support\Carbon;

/**
 * Single centralized validation authority for public SharedLink access,
 * ensuring expiration, revocation, password unlock, and IDOR/subtree scope
 * are enforced identically across browsing and download endpoints.
 */
class SharedLinkScopeResolver
{
    public function __construct(
        private readonly SharedLinkRepositoryInterface $sharedLinkRepository,
        private readonly ShareTokenGeneratorInterface $tokenGenerator,
        private readonly ShareUnlockTokenServiceInterface $unlockTokenService,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    /**
     * Resolve and validate share link state (existence, non-revoked, non-expired, active resource).
     * Does NOT require password unlock token so callers can render/return locked metadata if needed.
     *
     * @throws SharedLinkNotFoundException
     * @throws SharedLinkRevokedException
     * @throws SharedLinkExpiredException
     * @throws SharedResourceUnavailableException
     */
    public function resolveLinkRecord(string $plainToken, bool $logExpiredAttempt = true): SharedLink
    {
        $tokenHash = $this->tokenGenerator->hashToken($plainToken);
        $link = $this->sharedLinkRepository->findByTokenHash($tokenHash);

        if ($link === null) {
            throw new SharedLinkNotFoundException;
        }

        if ($link->isRevoked()) {
            throw new SharedLinkRevokedException;
        }

        if ($link->isExpired()) {
            if ($logExpiredAttempt) {
                $this->activityLogger->record(new RecordActivityDTO(
                    logName: 'shared_links',
                    event: ActivityEvent::SHARED_LINK_EXPIRED_ATTEMPT->value,
                    description: 'محاولة فتح رابط مشاركة منتهي الصلاحية.',
                    subject: $link,
                    properties: [
                        'shared_link_uuid' => $link->uuid,
                        'resource_type' => $link->resource_type,
                        'resource_id' => $link->resource_id,
                    ],
                ));
            }

            throw new SharedLinkExpiredException;
        }

        // Ensure the underlying shared folder/file is still active (not soft-deleted or incomplete).
        if ($link->resource_type === ShareResourceType::FOLDER->value) {
            if ($this->sharedLinkRepository->findActiveFolder((int) $link->resource_id) === null) {
                throw new SharedResourceUnavailableException;
            }
        } elseif ($this->sharedLinkRepository->findActiveFile((int) $link->resource_id) === null) {
            throw new SharedResourceUnavailableException;
        }

        return $link;
    }

    public function isUnlocked(SharedLink $link, ?string $unlockToken): bool
    {
        if (! $link->requiresPassword()) {
            return true;
        }

        return $this->unlockTokenService->verify($link, $unlockToken);
    }

    /**
     * @throws SharePasswordRequiredException
     */
    public function assertUnlocked(SharedLink $link, ?string $unlockToken): void
    {
        if (! $this->isUnlocked($link, $unlockToken)) {
            throw new SharePasswordRequiredException;
        }
    }

    /**
     * Verify `$folderId` is strictly inside `$link`'s active folder subtree (preventing IDOR & post-move leakage).
     *
     * @return array{folder: Folder, breadcrumbs: list<array{id: int, name: string}>}
     *
     * @throws ShareOutOfScopeException
     */
    public function resolveScopedFolder(SharedLink $link, int $folderId, bool $logUnauthorized = true): array
    {
        if ($link->resource_type !== ShareResourceType::FOLDER->value) {
            if ($logUnauthorized) {
                $this->recordUnauthorizedAttempt($link, 'folder', $folderId);
            }
            throw ShareOutOfScopeException::resourceOutOfShareScope();
        }

        $folder = $this->sharedLinkRepository->findActiveFolder($folderId);

        if ($folder === null) {
            if ($logUnauthorized) {
                $this->recordUnauthorizedAttempt($link, 'folder', $folderId);
            }
            throw ShareOutOfScopeException::resourceOutOfShareScope();
        }

        $breadcrumbs = $this->sharedLinkRepository->resolveScopedAncestorChain($folder, (int) $link->resource_id);

        if ($breadcrumbs === null) {
            if ($logUnauthorized) {
                $this->recordUnauthorizedAttempt($link, 'folder', $folderId);
            }
            throw ShareOutOfScopeException::resourceOutOfShareScope();
        }

        return [
            'folder' => $folder,
            'breadcrumbs' => $breadcrumbs,
        ];
    }

    /**
     * Verify `$fileId` belongs strictly to `$link`'s target file or an active folder inside `$link`'s subtree.
     *
     * @return array{file: File, breadcrumbs: list<array{id: int, name: string}>}
     *
     * @throws ShareOutOfScopeException
     */
    public function resolveScopedFile(SharedLink $link, int $fileId, bool $logUnauthorized = true): array
    {
        $file = $this->sharedLinkRepository->findActiveFile($fileId);

        if ($file === null) {
            if ($logUnauthorized) {
                $this->recordUnauthorizedAttempt($link, 'file', $fileId);
            }
            throw ShareOutOfScopeException::resourceOutOfShareScope();
        }

        if ($link->resource_type === ShareResourceType::FILE->value) {
            if ((int) $file->id !== (int) $link->resource_id) {
                if ($logUnauthorized) {
                    $this->recordUnauthorizedAttempt($link, 'file', $fileId);
                }
                throw ShareOutOfScopeException::resourceOutOfShareScope();
            }

            return [
                'file' => $file,
                'breadcrumbs' => [],
            ];
        }

        $parentFolder = $this->sharedLinkRepository->findActiveFolder((int) $file->folder_id);

        if ($parentFolder === null) {
            if ($logUnauthorized) {
                $this->recordUnauthorizedAttempt($link, 'file', $fileId);
            }
            throw ShareOutOfScopeException::resourceOutOfShareScope();
        }

        $breadcrumbs = $this->sharedLinkRepository->resolveScopedAncestorChain($parentFolder, (int) $link->resource_id);

        if ($breadcrumbs === null) {
            if ($logUnauthorized) {
                $this->recordUnauthorizedAttempt($link, 'file', $fileId);
            }
            throw ShareOutOfScopeException::resourceOutOfShareScope();
        }

        return [
            'file' => $file,
            'breadcrumbs' => $breadcrumbs,
        ];
    }

    public function recordUnauthorizedAttempt(SharedLink $link, string $targetType, int $targetId): void
    {
        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'shared_links',
            event: ActivityEvent::SHARED_LINK_UNAUTHORIZED_ATTEMPT->value,
            description: 'محاولة وصول غير مصرح بها خارج نطاق رابط المشاركة.',
            subject: $link,
            properties: [
                'shared_link_uuid' => $link->uuid,
                'attempted_resource_type' => $targetType,
                'attempted_resource_id' => $targetId,
            ],
        ));
    }

    /**
     * Validate link, unlock state, file scope, mode permission, and S3 existence,
     * then generate a short-lived pre-signed URL for either inline preview or attachment download.
     *
     * @return array{
     *     url: string,
     *     expires_in_minutes: int,
     *     expires_in_seconds: int,
     *     expires_at: string,
     *     file: File,
     *     shared_link: SharedLink
     * }
     *
     * @throws ShareOutOfScopeException
     * @throws ShareDownloadDisabledException
     * @throws SharedResourceUnavailableException
     * @throws ArchiveStorageException
     */
    public function issueScopedFilePresignedUrl(
        string $plainToken,
        int $fileId,
        ?string $unlockToken,
        string $mode,
        ArchiveCloudStorageInterface $cloudStorage,
        SharingSettingsProviderInterface $settings,
    ): array {
        $link = $this->resolveLinkRecord($plainToken);
        $this->assertUnlocked($link, $unlockToken);

        $resolved = $this->resolveScopedFile($link, $fileId);

        if ($mode === 'view') {
            if (! $link->allow_view) {
                $this->recordUnauthorizedAttempt($link, 'file', $fileId);
                throw ShareOutOfScopeException::viewDisabled();
            }
        } elseif (! $link->allow_download || ! $settings->allowDownloadByDefault()) {
            $this->recordUnauthorizedAttempt($link, 'file', $fileId);
            throw new ShareDownloadDisabledException;
        }

        $file = $resolved['file'];

        if (! $cloudStorage->isCloudConfigured() || ! $cloudStorage->existsOnCloud((string) $file->storage_key)) {
            throw new SharedResourceUnavailableException('الملف المطلوب غير متوفر حالياً في التخزين السحابي.');
        }

        $ttlMinutes = max(1, $settings->downloadUrlTtlMinutes());

        $url = $mode === 'view'
            ? $cloudStorage->temporaryViewUrl(
                storageKey: (string) $file->storage_key,
                responseMimeType: $file->mime_type,
                ttlMinutes: $ttlMinutes,
            )
            : $cloudStorage->temporaryDownloadUrl(
                storageKey: (string) $file->storage_key,
                originalName: (string) $file->original_name,
                ttlMinutes: $ttlMinutes,
            );

        if ($url === null || trim($url) === '') {
            throw new ArchiveStorageException('تعذر إنشاء الرابط المؤقت من AWS S3.');
        }

        return [
            'url' => $url,
            'expires_in_minutes' => $ttlMinutes,
            'expires_in_seconds' => $ttlMinutes * 60,
            'expires_at' => Carbon::now()->addMinutes($ttlMinutes)->toISOString(),
            'file' => $file,
            'shared_link' => $link,
        ];
    }
}
