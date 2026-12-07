<?php

namespace App\Modules\Auth\Application\DTOs;

final readonly class VerifyPasswordResetOtpDTO
{
    public function __construct(
        public string $email,
        public string $code,
        public ?string $ipAddress = null,
    ) {}

    /**
     * @param  array{email: string, code: string}  $data
     */
    public static function fromArray(array $data, ?string $ipAddress = null): self
    {
        return new self(
            email: strtolower(trim($data['email'])),
            code: trim($data['code']),
            ipAddress: $ipAddress,
        );
    }
}
