<?php

namespace App\Modules\SharedLinks\Domain\Contracts;

use App\Models\SharedLink;
use Carbon\CarbonInterface;

interface ShareUnlockTokenServiceInterface
{
    /**
     * @return array{token: string, expires_at: CarbonInterface}
     */
    public function issue(SharedLink $link): array;

    public function verify(SharedLink $link, ?string $unlockToken): bool;
}
