<?php

namespace App\Modules\Auth\Application\DTOs;

final readonly class SendPasswordResetOtpResultDTO
{
    public function __construct(
        public string $email,
        public string $code,
        public int $expiresInSeconds,
        public int $resendAfterSeconds,
    ) {}
}
