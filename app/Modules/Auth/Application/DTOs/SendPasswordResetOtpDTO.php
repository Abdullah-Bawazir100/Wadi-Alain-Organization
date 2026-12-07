<?php

namespace App\Modules\Auth\Application\DTOs;

final readonly class SendPasswordResetOtpDTO
{
    public function __construct(
        public string $email,
        public bool $isResend = false,
        public ?string $ipAddress = null,
    ) {}

    /**
     * @param  array{email: string}  $data
     */
    public static function fromArray(array $data, bool $isResend = false, ?string $ipAddress = null): self
    {
        return new self(
            email: strtolower(trim($data['email'])),
            isResend: $isResend,
            ipAddress: $ipAddress,
        );
    }
}
