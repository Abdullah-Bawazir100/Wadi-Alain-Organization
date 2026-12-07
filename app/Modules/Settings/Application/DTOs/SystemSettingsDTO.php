<?php

namespace App\Modules\Settings\Application\DTOs;

final readonly class SystemSettingsDTO
{
    public function __construct(
        public int $passwordMinLength,
        public int $loginMaxAttempts,
        public int $loginLockoutMinutes,
    ) {}

    /**
     * @return array{
     *     password_min_length: int,
     *     login_max_attempts: int,
     *     login_lockout_minutes: int
     * }
     */
    public function toArray(): array
    {
        return [
            'password_min_length' => $this->passwordMinLength,
            'login_max_attempts' => $this->loginMaxAttempts,
            'login_lockout_minutes' => $this->loginLockoutMinutes,
        ];
    }
}
