<?php

namespace App\Modules\SharedLinks\Application\Actions;

use App\Models\SharedLink;
use App\Models\User;
use App\Modules\SharedLinks\Application\DTOs\UpdateSharedLinkDTO;
use App\Modules\SharedLinks\Domain\Exceptions\NeverExpiresDisabledException;
use App\Modules\SharedLinks\Domain\Exceptions\PasswordProtectionDisabledException;
use App\Modules\SharedLinks\Domain\Exceptions\SharedLinkNotFoundException;
use App\Modules\SharedLinks\Domain\Exceptions\SharedLinkRevokedException;
use App\Modules\SharedLinks\Domain\Exceptions\ShareDownloadDisabledException;
use App\Modules\SharedLinks\Domain\Exceptions\ShareOutOfScopeException;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Modules\SharedLinks\Domain\Services\SharedLinkAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class UpdateSharedLinkAction
{
    public function __construct(
        private readonly SharedLinkRepositoryInterface $sharedLinkRepository,
        private readonly SharingSettingsProviderInterface $settings,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly SharedLinkAccessGuard $accessGuard = new SharedLinkAccessGuard,
    ) {}

    /**
     * @throws SharedLinkNotFoundException
     * @throws ShareOutOfScopeException
     * @throws SharedLinkRevokedException
     * @throws PasswordProtectionDisabledException
     * @throws NeverExpiresDisabledException
     * @throws ShareDownloadDisabledException
     */
    public function execute(UpdateSharedLinkDTO $dto, ?User $actor = null): SharedLink
    {
        $link = $this->sharedLinkRepository->findByUuid($dto->shareUuid);

        if ($link === null) {
            throw new SharedLinkNotFoundException;
        }

        $this->accessGuard->assertCanUpdateLink($actor, $link);

        if ($link->isRevoked()) {
            throw new SharedLinkRevokedException('لا يمكن تعديل رابط مشاركة ملغى.');
        }

        $attributes = [];

        if ($dto->hasTitle) {
            $attributes['title'] = $dto->title !== null && trim($dto->title) !== '' ? trim($dto->title) : null;
        }

        if ($dto->neverExpires === true) {
            if (! $this->settings->allowNeverExpires()) {
                throw new NeverExpiresDisabledException;
            }

            $attributes['expires_at'] = null;
        } elseif ($dto->durationHours !== null) {
            $attributes['expires_at'] = Carbon::now()->addHours(max(1, $dto->durationHours));
        } elseif ($dto->neverExpires === false && ($link->getAttributes()['expires_at'] ?? null) === null) {
            $attributes['expires_at'] = Carbon::now()->addHours(max(1, $this->settings->defaultDurationHours()));
        }

        $resultingAllowView = $dto->allowView ?? (bool) $link->allow_view;
        $resultingAllowDownload = $dto->allowDownload ?? (bool) $link->allow_download;

        if (! $resultingAllowView && ! $resultingAllowDownload) {
            throw ShareOutOfScopeException::viewDisabled('يجب تفعيل خيار العرض أو التنزيل على الأقل.');
        }

        if ($dto->allowView !== null) {
            $attributes['allow_view'] = $dto->allowView;
        }

        if ($dto->allowDownload !== null) {
            if ($dto->allowDownload && ! $this->settings->allowDownloadByDefault()) {
                throw new ShareDownloadDisabledException;
            }

            $attributes['allow_download'] = $dto->allowDownload;
        }

        if ($dto->hasPassword) {
            if ($dto->password !== null && trim($dto->password) !== '') {
                if (! $this->settings->allowPasswordProtection()) {
                    throw new PasswordProtectionDisabledException;
                }

                $attributes['password_hash'] = Hash::make($dto->password);
            } else {
                $attributes['password_hash'] = null;
            }
        }

        if ($attributes === []) {
            return $link;
        }

        $updated = $this->sharedLinkRepository->update($link, $attributes);

        $rawExpiresAt = $updated->getAttributes()['expires_at'] ?? null;

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'shared_links',
            event: ActivityEvent::UPDATED->value,
            description: 'تم تحديث إعدادات رابط المشاركة.',
            subject: $updated,
            causer: $actor,
            properties: [
                'shared_link_uuid' => $updated->uuid,
                'allow_view' => $updated->allow_view,
                'allow_download' => $updated->allow_download,
                'password_protected' => $updated->requiresPassword(),
                'expires_at' => $rawExpiresAt !== null ? Carbon::parse($rawExpiresAt)->toISOString() : null,
                'never_expires' => $rawExpiresAt === null,
            ],
        ));

        return $updated;
    }
}
