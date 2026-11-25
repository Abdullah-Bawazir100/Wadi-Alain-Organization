<?php

namespace App\Modules\Auth\Application\DTOs;

final readonly class LoginDTO
{
    public function __construct(
        public string $identifier,
        public string $password,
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
            identifier: trim((string) $data['user_name']),
            password: (string) $data['password'],
            deviceName: $deviceName,
            ipAddress: $ipAddress,
        );
    }
}
