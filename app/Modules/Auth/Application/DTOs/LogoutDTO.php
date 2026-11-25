<?php

namespace App\Modules\Auth\Application\DTOs;

final readonly class LogoutDTO
{
    public function __construct(
        public bool $allDevices = false,
        public ?string $ipAddress = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, ?string $ipAddress = null): self
    {
        return new self(
            allDevices: (bool) ($data['all_devices'] ?? false),
            ipAddress: $ipAddress,
        );
    }
}
