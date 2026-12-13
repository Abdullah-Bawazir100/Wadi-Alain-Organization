<?php

namespace App\Modules\SharedLinks\Application\Actions;

use App\Models\Folder;
use App\Models\SharedLink;
use App\Modules\SharedLinks\Application\DTOs\PublicShareFolderFilterDTO;
use App\Modules\SharedLinks\Application\Services\SharedLinkScopeResolver;
use App\Modules\SharedLinks\Application\Services\SharePortalBrandingResolver;
use App\Modules\SharedLinks\Domain\Exceptions\ShareOutOfScopeException;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class BrowsePublicSharedFolderAction
{
    public function __construct(
        private readonly SharedLinkScopeResolver $scopeResolver,
        private readonly SharedLinkRepositoryInterface $sharedLinkRepository,
        private readonly SharePortalBrandingResolver $brandingResolver,
        private readonly SharingSettingsProviderInterface $settings,
    ) {}

    /**
     * @return array{
     *     organization: array{name: string, name_en: string, logo_url: ?string, portal_title: string, portal_title_en: string},
     *     shared_link: SharedLink,
     *     allow_download: bool,
     *     breadcrumbs: list<array{id: int, name: string}>,
     *     folder: Folder,
     *     children: Collection<int, Folder>,
     *     files: LengthAwarePaginator
     * }
     */
    public function execute(
        string $plainToken,
        int $folderId,
        ?string $unlockToken = null,
        ?PublicShareFolderFilterDTO $filter = null,
    ): array {
        $link = $this->scopeResolver->resolveLinkRecord($plainToken);
        $this->scopeResolver->assertUnlocked($link, $unlockToken);

        if (! $link->allow_view) {
            throw ShareOutOfScopeException::viewDisabled();
        }

        $resolved = $this->scopeResolver->resolveScopedFolder($link, $folderId);
        $effectiveFilter = $filter ?? new PublicShareFolderFilterDTO;

        $children = $this->sharedLinkRepository->getActiveChildFolders((int) $resolved['folder']->id, $effectiveFilter->search);
        $files = $this->sharedLinkRepository->paginateActiveFilesInFolder((int) $resolved['folder']->id, $effectiveFilter);

        return [
            'organization' => $this->brandingResolver->branding(),
            'shared_link' => $link,
            'allow_download' => (bool) $link->allow_download && $this->settings->allowDownloadByDefault(),
            'breadcrumbs' => $resolved['breadcrumbs'],
            'folder' => $resolved['folder'],
            'children' => $children,
            'files' => $files,
        ];
    }
}
