<?php

namespace App\Modules\SharedLinks\Application\Actions;

use App\Models\File;
use App\Models\Folder;
use App\Models\SharedLink;
use App\Modules\SharedLinks\Application\DTOs\PublicShareFolderFilterDTO;
use App\Modules\SharedLinks\Application\Services\SharedLinkScopeResolver;
use App\Modules\SharedLinks\Application\Services\SharePortalBrandingResolver;
use App\Modules\SharedLinks\Domain\Enums\ShareResourceType;
use App\Modules\SharedLinks\Domain\Exceptions\ShareOutOfScopeException;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ResolvePublicShareAction
{
    public function __construct(
        private readonly SharedLinkScopeResolver $scopeResolver,
        private readonly SharedLinkRepositoryInterface $sharedLinkRepository,
        private readonly SharePortalBrandingResolver $brandingResolver,
        private readonly SharingSettingsProviderInterface $settings,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    /**
     * @return array{
     *     organization: array{name: string, name_en: string, logo_url: ?string, portal_title: string, portal_title_en: string},
     *     shared_link: SharedLink,
     *     requires_password: bool,
     *     unlocked: bool,
     *     allow_download: bool,
     *     breadcrumbs: list<array{id: int, name: string}>,
     *     folder: Folder|null,
     *     children: Collection<int, Folder>,
     *     files: LengthAwarePaginator|null,
     *     single_file: File|null
     * }
     *
     * @throws ShareOutOfScopeException
     */
    public function execute(
        string $plainToken,
        ?string $unlockToken = null,
        ?PublicShareFolderFilterDTO $filter = null,
        bool $recordAccess = true,
    ): array {
        $link = $this->scopeResolver->resolveLinkRecord($plainToken);
        $branding = $this->brandingResolver->branding();
        $unlocked = $this->scopeResolver->isUnlocked($link, $unlockToken);
        $effectiveAllowDownload = (bool) $link->allow_download && $this->settings->allowDownloadByDefault();

        if (! $unlocked) {
            return [
                'organization' => $branding,
                'shared_link' => $link,
                'requires_password' => true,
                'unlocked' => false,
                'allow_download' => false,
                'breadcrumbs' => [],
                'folder' => null,
                'children' => collect(),
                'files' => null,
                'single_file' => null,
            ];
        }

        if (! $link->allow_view && ! $effectiveAllowDownload) {
            throw ShareOutOfScopeException::viewDisabled();
        }

        $effectiveFilter = $filter ?? new PublicShareFolderFilterDTO;

        if ($link->resource_type === ShareResourceType::FOLDER->value) {
            if (! $link->allow_view) {
                throw ShareOutOfScopeException::viewDisabled();
            }

            $resolved = $this->scopeResolver->resolveScopedFolder($link, (int) $link->resource_id);
            $children = $this->sharedLinkRepository->getActiveChildFolders((int) $resolved['folder']->id, $effectiveFilter->search);
            $files = $this->sharedLinkRepository->paginateActiveFilesInFolder((int) $resolved['folder']->id, $effectiveFilter);

            if ($recordAccess) {
                $this->recordShareAccess($link);
            }

            return [
                'organization' => $branding,
                'shared_link' => $link,
                'requires_password' => $link->requiresPassword(),
                'unlocked' => true,
                'allow_download' => $effectiveAllowDownload,
                'breadcrumbs' => $resolved['breadcrumbs'],
                'folder' => $resolved['folder'],
                'children' => $children,
                'files' => $files,
                'single_file' => null,
            ];
        }

        $resolvedFile = $this->scopeResolver->resolveScopedFile($link, (int) $link->resource_id);

        if ($recordAccess) {
            $this->recordShareAccess($link);
        }

        return [
            'organization' => $branding,
            'shared_link' => $link,
            'requires_password' => $link->requiresPassword(),
            'unlocked' => true,
            'allow_download' => $effectiveAllowDownload,
            'breadcrumbs' => [
                [
                    'id' => (int) $resolvedFile['file']->id,
                    'name' => (string) $resolvedFile['file']->original_name,
                ],
            ],
            'folder' => null,
            'children' => collect(),
            'files' => null,
            'single_file' => $resolvedFile['file'],
        ];
    }

    private function recordShareAccess(SharedLink $link): void
    {
        $this->sharedLinkRepository->recordAccess($link);

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'shared_links',
            event: ActivityEvent::SHARED_LINK_ACCESSED->value,
            description: 'تم فتح رابط المشاركة واستعراض محتواه.',
            subject: $link,
            properties: [
                'shared_link_uuid' => $link->uuid,
                'resource_type' => $link->resource_type,
                'resource_id' => $link->resource_id,
            ],
        ));
    }
}
