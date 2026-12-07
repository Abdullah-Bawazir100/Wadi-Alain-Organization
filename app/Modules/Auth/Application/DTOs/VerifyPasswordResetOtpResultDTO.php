<?php

namespace App\Modules\Auth\Application\DTOs;

final readonly class VerifyPasswordResetOtpResultDTO
{
    public function __construct(
        public string $resetToken,
        public int $expiresInSeconds,
        public string $tokenType = 'Bearer',
    ) {}
}
