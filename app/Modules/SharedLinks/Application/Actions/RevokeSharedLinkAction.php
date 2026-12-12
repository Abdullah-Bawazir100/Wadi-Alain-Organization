<?php

namespace App\Modules\SharedLinks\Application\Actions;

use App\Models\SharedLink;
use App\Models\User;
use App\Modules\SharedLinks\Domain\Exceptions\SharedLinkNotFoundException;
use App\Modules\SharedLinks\Domain\Exceptions\SharedLinkRevokedException;
use App\Modules\SharedLinks\Domain\Exceptions\ShareOutOfScopeException;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Modules\SharedLinks\Domain\Services\SharedLinkAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;

class RevokeSharedLinkAction
{
    public function __construct(
        private readonly SharedLinkRepositoryInterface $sharedLinkRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly SharedLinkAccessGuard $accessGuard = new SharedLinkAccessGuard,
    ) {}

    /**
     * @throws SharedLinkNotFoundException
     * @throws ShareOutOfScopeException
     * @throws SharedLinkRevokedException
     */
    public function execute(string $uuid, ?User $actor = null): SharedLink
    {
        $link = $this->sharedLinkRepository->findByUuid($uuid);

        if ($link === null) {
            throw new SharedLinkNotFoundException;
        }

        $this->accessGuard->assertCanRevokeLink($actor, $link);

        if ($link->isRevoked()) {
            throw new SharedLinkRevokedException('تم إلغاء رابط المشاركة هذا مسبقاً.');
        }

        $revoked = $this->sharedLinkRepository->revoke($link, $actor?->id);

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'shared_links',
            event: ActivityEvent::SHARED_LINK_REVOKED->value,
            description: 'تم إلغاء رابط المشاركة وإيقاف الوصول إليه فوراً.',
            subject: $revoked,
            causer: $actor,
            properties: [
                'shared_link_uuid' => $revoked->uuid,
                'resource_type' => $revoked->resource_type,
                'resource_id' => $revoked->resource_id,
            ],
        ));

        return $revoked;
    }
}
