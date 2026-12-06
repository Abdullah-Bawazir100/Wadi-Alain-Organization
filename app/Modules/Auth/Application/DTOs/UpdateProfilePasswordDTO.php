<?php

namespace App\Modules\Auth\Application\DTOs;

final readonly class UpdateProfilePasswordDTO
{
    public function __construct(
        public string $newPassword,
        public ?string $ipAddress = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, ?string $ipAddress = null): self
    {
        return new self(
            newPassword: (string) $data['new_password'],
            ipAddress: $ipAddress,
        );
    }
}
