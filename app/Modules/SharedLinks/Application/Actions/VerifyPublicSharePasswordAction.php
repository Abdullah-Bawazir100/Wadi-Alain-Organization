<?php

namespace App\Modules\SharedLinks\Application\Actions;

use App\Modules\SharedLinks\Application\Services\SharedLinkScopeResolver;
use App\Modules\SharedLinks\Application\Services\SharePortalBrandingResolver;
use App\Modules\SharedLinks\Domain\Contracts\ShareUnlockTokenServiceInterface;
use App\Modules\SharedLinks\Domain\Exceptions\InvalidSharePasswordException;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Hash;

class VerifyPublicSharePasswordAction
{
    public function __construct(
        private readonly SharedLinkScopeResolver $scopeResolver,
        private readonly ShareUnlockTokenServiceInterface $unlockTokenService,
        private readonly SharePortalBrandingResolver $brandingResolver,
    ) {}

    /**
     * @return array{
     *     organization: array{name: string, name_en: string, logo_url: ?string, portal_title: string, portal_title_en: string},
     *     unlock_token: string,
     *     expires_at: CarbonInterface
     * }
     *
     * @throws InvalidSharePasswordException
     */
    public function execute(string $plainToken, string $password): array
    {
        $link = $this->scopeResolver->resolveLinkRecord($plainToken);

        if ($link->requiresPassword() && ! Hash::check($password, (string) $link->password_hash)) {
            $this->scopeResolver->recordUnauthorizedAttempt($link, $link->resource_type, (int) $link->resource_id);
            throw new InvalidSharePasswordException;
        }

        $issued = $this->unlockTokenService->issue($link);

        return [
            'organization' => $this->brandingResolver->branding(),
            'unlock_token' => $issued['token'],
            'expires_at' => $issued['expires_at'],
        ];
    }
}
