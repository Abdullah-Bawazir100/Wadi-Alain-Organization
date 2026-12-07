<?php

namespace App\Modules\Settings\Application\DTOs;

final readonly class UpdateSystemSettingsDTO
{
    public function __construct(
        public ?int $passwordMinLength = null,
        public ?int $loginMaxAttempts = null,
        public ?int $loginLockoutMinutes = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            passwordMinLength: array_key_exists('password_min_length', $data) && $data['password_min_length'] !== null
                ? (int) $data['password_min_length']
                : null,
            loginMaxAttempts: array_key_exists('login_max_attempts', $data) && $data['login_max_attempts'] !== null
                ? (int) $data['login_max_attempts']
                : null,
            loginLockoutMinutes: array_key_exists('login_lockout_minutes', $data) && $data['login_lockout_minutes'] !== null
                ? (int) $data['login_lockout_minutes']
                : null,
        );
    }
}
