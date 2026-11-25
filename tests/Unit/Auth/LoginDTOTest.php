<?php

namespace Tests\Unit\Auth;

use App\Modules\Auth\Application\DTOs\LoginDTO;
use PHPUnit\Framework\TestCase;

class LoginDTOTest extends TestCase
{
    public function test_login_dto_trims_identifier_and_applies_default_device_name(): void
    {
        $dto = LoginDTO::fromArray([
            'user_name' => '  771234567  ',
            'password' => 'Secret1234',
        ], '127.0.0.1');

        $this->assertSame('771234567', $dto->identifier);
        $this->assertSame('Secret1234', $dto->password);
        $this->assertSame('api-token', $dto->deviceName);
        $this->assertSame('127.0.0.1', $dto->ipAddress);
    }

    public function test_login_dto_keeps_custom_device_name(): void
    {
        $dto = LoginDTO::fromArray([
            'user_name' => '771234567',
            'password' => 'Secret1234',
            'device_name' => '  iPhone 16  ',
        ]);

        $this->assertSame('iPhone 16', $dto->deviceName);
    }
}
