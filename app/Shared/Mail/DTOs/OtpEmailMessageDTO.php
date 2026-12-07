<?php

namespace App\Shared\Mail\DTOs;

final readonly class OtpEmailMessageDTO
{
    public function __construct(
        public string $recipientEmail,
        public string $recipientName,
        public string $code,
        public int $expiresInSeconds,
        public string $purpose = 'password_reset',
    ) {}

    public function expiresDurationArabic(): string
    {
        if ($this->expiresInSeconds < 60) {
            return "{$this->expiresInSeconds} ثانية";
        }

        $minutes = (int) ceil($this->expiresInSeconds / 60);

        return match ($minutes) {
            1 => 'دقيقة واحدة',
            2 => 'دقيقتين',
            default => $minutes <= 10 ? "{$minutes} دقائق" : "{$minutes} دقيقة",
        };
    }
}
