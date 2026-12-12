<?php

namespace App\Modules\SharedLinks\Application\Actions;

use App\Models\File;
use App\Models\SharedLink;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\SharedLinks\Application\Services\SharedLinkScopeResolver;
use App\Modules\SharedLinks\Domain\Exceptions\SharedResourceUnavailableException;
use App\Modules\SharedLinks\Domain\Exceptions\ShareOutOfScopeException;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;

class GeneratePublicFileViewUrlAction
{
    public function __construct(
        private readonly SharedLinkScopeResolver $scopeResolver,
        private readonly SharedLinkRepositoryInterface $sharedLinkRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly SharingSettingsProviderInterface $settings,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    /**
     * Issue a short-lived inline preview S3 Pre-Signed URL for a file within a shared link's scope.
     *
     * @return array{
     *     view_url: string,
     *     expires_in_minutes: int,
     *     expires_in_seconds: int,
     *     expires_at: string,
     *     file: File,
     *     shared_link: SharedLink
     * }
     *
     * @throws ShareOutOfScopeException
     * @throws SharedResourceUnavailableException
     * @throws ArchiveStorageException
     */
    public function execute(string $plainToken, int $fileId, ?string $unlockToken = null): array
    {
        $issued = $this->scopeResolver->issueScopedFilePresignedUrl(
            plainToken: $plainToken,
            fileId: $fileId,
            unlockToken: $unlockToken,
            mode: 'view',
            cloudStorage: $this->cloudStorage,
            settings: $this->settings,
        );

        $this->sharedLinkRepository->recordAccess($issued['shared_link']);

        $file = $issued['file'];

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'shared_links',
            event: ActivityEvent::SHARED_LINK_ACCESSED->value,
            description: "تم فتح معاينة الملف ({$file->original_name}) عبر رابط المشاركة.",
            subject: $issued['shared_link'],
            properties: [
                'shared_link_uuid' => $issued['shared_link']->uuid,
                'file_id' => $file->id,
                'original_name' => $file->original_name,
                'view_ttl_minutes' => $issued['expires_in_minutes'],
            ],
        ));

        return [
            'view_url' => $issued['url'],
            'expires_in_minutes' => $issued['expires_in_minutes'],
            'expires_in_seconds' => $issued['expires_in_seconds'],
            'expires_at' => $issued['expires_at'],
            'file' => $file,
            'shared_link' => $issued['shared_link'],
        ];
    }
}
