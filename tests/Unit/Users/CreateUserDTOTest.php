<?php

namespace Tests\Unit\Users;

use App\Modules\Users\Application\DTOs\CreateUserDTO;
use PHPUnit\Framework\TestCase;

class CreateUserDTOTest extends TestCase
{
    public function test_create_user_dto_derives_user_name_from_phone_and_sets_forced_password_change(): void
    {
        $dto = CreateUserDTO::fromArray([
            'name' => '  أحمد محمد  ',
            'phone' => '  771234567  ',
            'email' => '  ahmed@example.com  ',
            'department_id' => 3,
        ]);

        $this->assertSame('أحمد محمد', $dto->name);
        $this->assertSame('771234567', $dto->phone);
        $this->assertSame('ahmed@example.com', $dto->email);
        $this->assertSame(3, $dto->departmentId);
        $this->assertTrue($dto->isActive);

        $this->assertSame([
            'department_id' => 3,
            'name' => 'أحمد محمد',
            'phone' => '771234567',
            'user_name' => '771234567',
            'email' => 'ahmed@example.com',
            'password' => 'TempPass12',
            'is_active' => true,
            'must_change_password' => true,
        ], $dto->toArray('TempPass12'));
    }

    public function test_create_user_dto_handles_optional_null_fields(): void
    {
        $dto = CreateUserDTO::fromArray([
            'name' => 'سارة علي',
            'phone' => '779876543',
            'email' => '   ',
        ]);

        $this->assertNull($dto->email);
        $this->assertNull($dto->departmentId);
        $this->assertSame('779876543', $dto->toArray('Secret1234')['user_name']);
    }

    public function test_create_user_dto_respects_explicit_is_active_false(): void
    {
        $dto = CreateUserDTO::fromArray([
            'name' => 'علي حسن',
            'phone' => '771111111',
            'is_active' => false,
        ]);

        $this->assertFalse($dto->isActive);
        $this->assertFalse($dto->toArray('Secret1234')['is_active']);
    }
}
