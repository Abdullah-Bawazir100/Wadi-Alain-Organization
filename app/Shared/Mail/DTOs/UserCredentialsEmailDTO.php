<?php

namespace App\Shared\Mail\DTOs;

final readonly class UserCredentialsEmailDTO
{
    public function __construct(
        public string $recipientEmail,
        public string $recipientName,
        public string $userName,
        public string $temporaryPassword,
        public bool $mustChangePassword = true,
        public ?string $loginUrl = null,
    ) {}
}
