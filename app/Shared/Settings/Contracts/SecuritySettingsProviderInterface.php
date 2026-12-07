<?php

namespace App\Shared\Settings\Contracts;

interface SecuritySettingsProviderInterface
{
    public function passwordMinLength(): int;

    public function loginMaxAttempts(): int;

    public function loginLockoutMinutes(): int;
}
