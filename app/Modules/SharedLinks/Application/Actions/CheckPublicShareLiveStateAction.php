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
use App\Shared\Exceptions\DomainException;
use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

class CheckPublicShareLiveStateAction
{
    public function __construct(
        private readonly SharedLinkScopeResolver $scopeResolver,
        private readonly SharedLinkRepositoryInterface $sharedLinkRepository,
        private readonly SharePortalBrandingResolver $brandingResolver,
        private readonly SharingSettingsProviderInterface $settings,
    ) {}

    /**
     * Evaluate current live state and deterministic fingerprint for an open shared-link view
     * without generating duplicate audit logs or inflating access counters.
     *
     * @return array{
     *     status: 'active'|'locked'|'error',
     *     version: string,
     *     changed: bool,
     *     allow_view: bool,
     *     allow_download: bool,
     *     title: ?string,
     *     expires_at: ?string,
     *     server_time: string,
     *     error_code: ?string,
     *     message: ?string
     * }
     */
    public function execute(
        string $plainToken,
        ?string $unlockToken = null,
        ?int $folderId = null,
        ?PublicShareFolderFilterDTO $filter = null,
        ?string $previousVersion = null,
    ): array {
        $branding = $this->brandingResolver->branding();

        try {
            $link = $this->scopeResolver->resolveLinkRecord($plainToken, logExpiredAttempt: false);
            $unlocked = $this->scopeResolver->isUnlocked($link, $unlockToken);
            $effectiveAllowDownload = (bool) $link->allow_download && $this->settings->allowDownloadByDefault();

            if (! $unlocked) {
                $version = $this->fingerprintFromResolvedData([
                    'organization' => $branding,
                    'shared_link' => $link,
                    'unlocked' => false,
                    'allow_download' => false,
                ]);

                return [
                    'status' => 'locked',
                    'version' => $version,
                    'changed' => $this->hasVersionChanged($previousVersion, $version),
                    'allow_view' => false,
                    'allow_download' => false,
                    'title' => $link->title,
                    'expires_at' => $this->safeCarbon($link, 'expires_at')?->toISOString(),
                    'server_time' => now()->toISOString(),
                    'error_code' => null,
                    'message' => null,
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

                $targetFolderId = $folderId ?? (int) $link->resource_id;
                $resolved = $this->scopeResolver->resolveScopedFolder($link, $targetFolderId, logUnauthorized: false);
                $children = $this->sharedLinkRepository->getActiveChildFolders((int) $resolved['folder']->id, $effectiveFilter->search);
                $files = $this->sharedLinkRepository->paginateActiveFilesInFolder((int) $resolved['folder']->id, $effectiveFilter);

                $version = $this->fingerprintFromResolvedData([
                    'organization' => $branding,
                    'shared_link' => $link,
                    'unlocked' => true,
                    'allow_download' => $effectiveAllowDownload,
                    'breadcrumbs' => $resolved['breadcrumbs'],
                    'folder' => $resolved['folder'],
                    'children' => $children,
                    'files' => $files,
                    'single_file' => null,
                ]);
            } else {
                if ($folderId !== null) {
                    throw ShareOutOfScopeException::resourceOutOfShareScope();
                }

                $resolvedFile = $this->scopeResolver->resolveScopedFile($link, (int) $link->resource_id, logUnauthorized: false);

                $version = $this->fingerprintFromResolvedData([
                    'organization' => $branding,
                    'shared_link' => $link,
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
                ]);
            }

            return [
                'status' => 'active',
                'version' => $version,
                'changed' => $this->hasVersionChanged($previousVersion, $version),
                'allow_view' => (bool) $link->allow_view,
                'allow_download' => $effectiveAllowDownload,
                'title' => $link->title,
                'expires_at' => $this->safeCarbon($link, 'expires_at')?->toISOString(),
                'server_time' => now()->toISOString(),
                'error_code' => null,
                'message' => null,
            ];
        } catch (DomainException $exception) {
            $errorCode = (string) ($exception->errors()['code'] ?? 'SHARE_ERROR');
            $version = hash('sha256', (string) json_encode([
                'status' => 'error',
                'error_code' => $errorCode,
                'message' => $exception->getMessage(),
                'organization' => $branding,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return [
                'status' => 'error',
                'version' => $version,
                'changed' => $this->hasVersionChanged($previousVersion, $version),
                'allow_view' => false,
                'allow_download' => false,
                'title' => null,
                'expires_at' => null,
                'server_time' => now()->toISOString(),
                'error_code' => $errorCode,
                'message' => $exception->getMessage(),
            ];
        }
    }

    /**
     * Compute a deterministic SHA-256 fingerprint from already-resolved view data so
     * initial HTML render and subsequent `/live` heartbeats stay byte-for-byte consistent.
     *
     * @param  array<string, mixed>  $data
     */
    public function fingerprintFromResolvedData(array $data): string
    {
        /** @var SharedLink $link */
        $link = $data['shared_link'];
        $unlocked = (bool) ($data['unlocked'] ?? false);
        $org = (array) ($data['organization'] ?? []);

        $brandingSnapshot = [
            'name' => (string) ($org['name'] ?? ''),
            'name_en' => (string) ($org['name_en'] ?? ''),
            'portal_title' => (string) ($org['portal_title'] ?? ''),
            'portal_title_en' => (string) ($org['portal_title_en'] ?? ''),
        ];

        if (! $unlocked) {
            $payload = [
                'status' => 'locked',
                'uuid' => (string) $link->uuid,
                'expires_at' => $this->safeCarbon($link, 'expires_at')?->timestamp,
                'revoked_at' => $this->safeCarbon($link, 'revoked_at')?->timestamp,
                'pw' => substr((string) $link->password_hash, 0, 16),
                'organization' => $brandingSnapshot,
            ];

            return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        /** @var Folder|null $folder */
        $folder = $data['folder'] ?? null;
        /** @var Collection<int, Folder> $children */
        $children = $data['children'] ?? collect();
        /** @var LengthAwarePaginator|null $files */
        $files = $data['files'] ?? null;
        /** @var File|null $singleFile */
        $singleFile = $data['single_file'] ?? null;

        $payload = [
            'status' => 'active',
            'uuid' => (string) $link->uuid,
            'title' => $link->title,
            'allow_view' => (bool) $link->allow_view,
            'allow_download' => (bool) ($data['allow_download'] ?? false),
            'requires_password' => $link->requiresPassword(),
            'pw' => substr((string) $link->password_hash, 0, 16),
            'expires_at' => $this->safeCarbon($link, 'expires_at')?->timestamp,
            'revoked_at' => $this->safeCarbon($link, 'revoked_at')?->timestamp,
            'organization' => $brandingSnapshot,
            'breadcrumbs' => array_values(array_map(
                static fn (array $crumb): array => [
                    'id' => (int) ($crumb['id'] ?? 0),
                    'name' => (string) ($crumb['name'] ?? ''),
                ],
                (array) ($data['breadcrumbs'] ?? [])
            )),
            'folder' => $folder !== null ? [
                'id' => (int) $folder->id,
                'name' => (string) $folder->name,
                'parent_id' => $folder->parent_id !== null ? (int) $folder->parent_id : null,
                'updated_at' => $this->safeCarbon($folder, 'updated_at')?->timestamp,
            ] : null,
            'children' => $children->map(fn (Folder $child): array => [
                'id' => (int) $child->id,
                'name' => (string) $child->name,
                'children_count' => (int) ($child->children_count ?? 0),
                'files_count' => (int) ($child->files_count ?? 0),
                'updated_at' => $this->safeCarbon($child, 'updated_at')?->timestamp,
            ])->values()->all(),
            'files' => $files !== null ? [
                'total' => (int) $files->total(),
                'current_page' => (int) $files->currentPage(),
                'items' => collect($files->items())->map(fn (File $file): array => [
                    'id' => (int) $file->id,
                    'original_name' => (string) $file->original_name,
                    'size' => (int) $file->size,
                    'mime_type' => $file->mime_type,
                    'extension' => $file->extension,
                    'updated_at' => $this->safeCarbon($file, 'updated_at')?->timestamp,
                ])->values()->all(),
            ] : null,
            'single_file' => $singleFile !== null ? [
                'id' => (int) $singleFile->id,
                'original_name' => (string) $singleFile->original_name,
                'size' => (int) $singleFile->size,
                'mime_type' => $singleFile->mime_type,
                'extension' => $singleFile->extension,
                'storage_key' => (string) $singleFile->storage_key,
                'updated_at' => $this->safeCarbon($singleFile, 'updated_at')?->timestamp,
            ] : null,
        ];

        return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function safeCarbon(Model $model, string $column): ?Carbon
    {
        $raw = $model->getAttributes()[$column] ?? null;

        if ($raw === null || $raw === '') {
            return null;
        }

        if ($raw instanceof Carbon) {
            return $raw;
        }

        try {
            return Carbon::parse($raw);
        } catch (Throwable) {
            return null;
        }
    }

    private function hasVersionChanged(?string $previousVersion, string $currentVersion): bool
    {
        $cleanPrevious = $previousVersion !== null ? trim($previousVersion) : '';

        return $cleanPrevious !== '' && ! hash_equals($cleanPrevious, $currentVersion);
    }
}
