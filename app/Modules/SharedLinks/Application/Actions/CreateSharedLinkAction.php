<?php

namespace App\Modules\SharedLinks\Application\Actions;

use App\Models\Folder;
use App\Models\SharedLink;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\FileNotFoundException;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\SharedLinks\Application\DTOs\CreateSharedLinkDTO;
use App\Modules\SharedLinks\Domain\Contracts\ShareTokenGeneratorInterface;
use App\Modules\SharedLinks\Domain\Enums\ShareResourceType;
use App\Modules\SharedLinks\Domain\Exceptions\NeverExpiresDisabledException;
use App\Modules\SharedLinks\Domain\Exceptions\PasswordProtectionDisabledException;
use App\Modules\SharedLinks\Domain\Exceptions\ProtectedShareTargetException;
use App\Modules\SharedLinks\Domain\Exceptions\ShareDownloadDisabledException;
use App\Modules\SharedLinks\Domain\Exceptions\SharedResourceUnavailableException;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Modules\SharedLinks\Domain\Services\SharedLinkAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;
use Illuminate\Support\Facades\Hash;

class CreateSharedLinkAction
{
    public function __construct(
        private readonly SharedLinkRepositoryInterface $sharedLinkRepository,
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ShareTokenGeneratorInterface $tokenGenerator,
        private readonly SharingSettingsProviderInterface $settings,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly SharedLinkAccessGuard $accessGuard = new SharedLinkAccessGuard,
    ) {}

    /**
     * @return array{
     *     shared_link: SharedLink,
     *     plain_token: string,
     *     share_url: string
     * }
     *
     * @throws FolderNotFoundException
     * @throws FileNotFoundException
     * @throws ProtectedShareTargetException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws SharedResourceUnavailableException
     * @throws PasswordProtectionDisabledException
     * @throws NeverExpiresDisabledException
     * @throws ShareDownloadDisabledException
     */
    public function execute(CreateSharedLinkDTO $dto, ?User $actor = null): array
    {
        if ($dto->neverExpires) {
            if (! $this->settings->allowNeverExpires()) {
                throw new NeverExpiresDisabledException;
            }

            $durationHours = null;
        } else {
            $durationHours = max(1, $dto->durationHours ?? $this->settings->defaultDurationHours());
        }

        $cleanPassword = $dto->password !== null && trim($dto->password) !== ''
            ? $dto->password
            : null;

        if ($cleanPassword !== null && ! $this->settings->allowPasswordProtection()) {
            throw new PasswordProtectionDisabledException;
        }

        $allowDownload = $dto->allowDownload ?? $this->settings->allowDownloadByDefault();

        if ($allowDownload && ! $this->settings->allowDownloadByDefault()) {
            throw new ShareDownloadDisabledException;
        }

        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName)
            ?? $this->folderRepository->findOrCreateRootFolder($rootName, $actor?->id);

        if ($dto->resourceType === ShareResourceType::FOLDER) {
            $folder = $this->folderRepository->findById($dto->resourceId);

            if ($folder === null) {
                throw new FolderNotFoundException;
            }

            $this->accessGuard->assertCanCreateForFolder($actor, $folder, $rootFolder);

            $departmentId = $folder->department_id !== null ? (int) $folder->department_id : null;
            $resourceLabel = (string) $folder->name;
        } else {
            $file = $this->fileRepository->findById($dto->resourceId);

            if ($file === null) {
                throw new FileNotFoundException;
            }

            $this->accessGuard->assertCanCreateForFile($actor, $file);

            /** @var Folder|null $parentFolder */
            $parentFolder = $file->folder;
            $departmentId = $parentFolder?->department_id !== null ? (int) $parentFolder->department_id : null;
            $resourceLabel = (string) $file->original_name;
        }

        $plainToken = $this->tokenGenerator->generatePlainToken();
        $tokenHash = $this->tokenGenerator->hashToken($plainToken);
        $expiresAt = $durationHours !== null ? now()->addHours($durationHours) : null;

        $sharedLink = $this->sharedLinkRepository->create([
            'token_hash' => $tokenHash,
            'token_encrypted' => $this->tokenGenerator->encryptToken($plainToken),
            'title' => $dto->title !== null && trim($dto->title) !== '' ? trim($dto->title) : null,
            'resource_type' => $dto->resourceType->value,
            'resource_id' => $dto->resourceId,
            'department_id' => $departmentId,
            'created_by' => $actor?->id,
            'expires_at' => $expiresAt,
            'allow_view' => $dto->allowView,
            'allow_download' => $allowDownload,
            'password_hash' => $cleanPassword !== null ? Hash::make($cleanPassword) : null,
        ]);

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'shared_links',
            event: ActivityEvent::SHARED_LINK_CREATED->value,
            description: "تم إنشاء رابط مشاركة للمورد ({$resourceLabel}).",
            subject: $sharedLink,
            causer: $actor,
            properties: [
                'shared_link_uuid' => $sharedLink->uuid,
                'resource_type' => $sharedLink->resource_type,
                'resource_id' => $sharedLink->resource_id,
                'department_id' => $sharedLink->department_id,
                'duration_hours' => $durationHours,
                'never_expires' => $dto->neverExpires,
                'allow_view' => $sharedLink->allow_view,
                'allow_download' => $sharedLink->allow_download,
                'password_protected' => $sharedLink->requiresPassword(),
            ],
        ));

        return [
            'shared_link' => $sharedLink,
            'plain_token' => $plainToken,
            'share_url' => $this->tokenGenerator->buildPublicUrl($plainToken),
        ];
    }
}
