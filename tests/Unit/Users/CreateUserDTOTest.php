<?php

namespace Tests\Unit\Users;

use App\Modules\Users\Application\DTOs\CreateUserDTO;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

class CreateUserDTOTest extends TestCase
{
    public function test_create_user_dto_derives_user_name_from_phone_and_parses_departments(): void
    {
        $dto = CreateUserDTO::fromArray([
            'name' => '  أحمد محمد  ',
            'phone' => '  771234567  ',
            'email' => '  ahmed@example.com  ',
            'department_ids' => [3, '5', 3],
        ]);

        $this->assertSame('أحمد محمد', $dto->name);
        $this->assertSame('771234567', $dto->phone);
        $this->assertSame('ahmed@example.com', $dto->email);
        $this->assertSame([3, 5], $dto->departmentIds);
        $this->assertNull($dto->image);
        $this->assertTrue($dto->isActive);

        $this->assertSame([
            'name' => 'أحمد محمد',
            'phone' => '771234567',
            'user_name' => '771234567',
            'email' => 'ahmed@example.com',
            'image' => null,
            'password' => 'TempPass12',
            'is_active' => true,
            'must_change_password' => true,
        ], $dto->toArray('TempPass12'));
    }

    public function test_create_user_dto_handles_optional_null_fields_and_uploaded_image(): void
    {
        $image = UploadedFile::fake()->image('avatar.png');

        $dto = CreateUserDTO::fromArray([
            'name' => 'سارة علي',
            'phone' => '779876543',
            'email' => '   ',
            'department_id' => 4,
            'image' => $image,
        ]);

        $this->assertNull($dto->email);
        $this->assertSame([4], $dto->departmentIds);
        $this->assertSame($image, $dto->image);
        $this->assertSame('users/images/test.png', $dto->toArray('Secret1234', 'users/images/test.png')['image']);
    }

    public function test_create_user_dto_respects_explicit_is_active_false(): void
    {
        $dto = CreateUserDTO::fromArray([
            'name' => 'علي حسن',
            'phone' => '771111111',
            'is_active' => false,
        ]);

        $this->assertFalse($dto->isActive);
        $this->assertSame([], $dto->departmentIds);
        $this->assertFalse($dto->toArray('Secret1234')['is_active']);
    }

    public function test_create_user_dto_uses_explicit_user_name_when_provided(): void
    {
        $dto = CreateUserDTO::fromArray([
            'name' => 'أحمد سالم',
            'phone' => '771112233',
            'user_name' => '  ahmed_salem  ',
        ]);

        $this->assertSame('ahmed_salem', $dto->userName);
        $this->assertSame('ahmed_salem', $dto->toArray('Secret1234')['user_name']);
        $this->assertSame('771112233', $dto->toArray('Secret1234')['phone']);
    }
}
