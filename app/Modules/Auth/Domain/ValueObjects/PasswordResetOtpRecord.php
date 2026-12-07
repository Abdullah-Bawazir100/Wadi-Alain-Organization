<?php

namespace App\Modules\Auth\Domain\ValueObjects;

use Carbon\CarbonImmutable;

final readonly class PasswordResetOtpRecord
{
    public function __construct(
        public string $email,
        public string $hashedToken,
        public int $attempts,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $expiresAt,
    ) {}
}
