<?php

namespace App\Modules\Auth\Application\DTOs;

final readonly class ChangePasswordDTO
{
    public function __construct(
        public string $currentPassword,
        public string $newPassword,
        public string $deviceName = 'api-token',
        public ?string $ipAddress = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, ?string $ipAddress = null): self
    {
        $deviceName = isset($data['device_name']) && trim((string) $data['device_name']) !== ''
            ? trim((string) $data['device_name'])
            : 'api-token';

        return new self(
            currentPassword: (string) $data['current_password'],
            newPassword: (string) $data['new_password'],
            deviceName: $deviceName,
            ipAddress: $ipAddress,
        );
    }
}
