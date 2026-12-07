<?php

namespace App\Modules\Settings\Infrastructure\Services;

use App\Modules\Settings\Application\Actions\GetSystemSettingsAction;
use App\Shared\Settings\Contracts\SecuritySettingsProviderInterface;

class DatabaseSecuritySettingsProvider implements SecuritySettingsProviderInterface
{
    public function __construct(
        private readonly GetSystemSettingsAction $getSystemSettingsAction,
    ) {}

    public function passwordMinLength(): int
    {
        return $this->getSystemSettingsAction->execute()->passwordMinLength;
    }

    public function loginMaxAttempts(): int
    {
        return $this->getSystemSettingsAction->execute()->loginMaxAttempts;
    }

    public function loginLockoutMinutes(): int
    {
        return $this->getSystemSettingsAction->execute()->loginLockoutMinutes;
    }
}
