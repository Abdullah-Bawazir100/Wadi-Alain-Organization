<?php

namespace Tests\Unit\Users;

use App\Modules\Users\Application\DTOs\UpdateUserDTO;
use PHPUnit\Framework\TestCase;

class UpdateUserDTOTest extends TestCase
{
    public function test_update_user_dto_syncs_user_name_when_phone_is_updated_and_parses_departments(): void
    {
        $dto = UpdateUserDTO::fromArray([
            'name' => '  سالم علي  ',
            'phone' => '  775554433  ',
            'department_ids' => [2, 5, 2],
        ]);

        $this->assertFalse($dto->isEmpty());
        $this->assertSame([2, 5], $dto->departmentIds);
        $this->assertFalse($dto->removeImage);
        $this->assertSame([
            'name' => 'سالم علي',
            'phone' => '775554433',
            'user_name' => '775554433',
        ], $dto->toArray());
    }

    public function test_update_user_dto_handles_partial_fields_and_explicit_nulls_including_image(): void
    {
        $empty = UpdateUserDTO::fromArray([]);
        $this->assertTrue($empty->isEmpty());
        $this->assertNull($empty->departmentIds);
        $this->assertFalse($empty->removeImage);
        $this->assertSame([], $empty->toArray());

        $partial = UpdateUserDTO::fromArray([
            'email' => null,
            'image' => null,
            'department_id' => null,
            'ignored' => 'value',
        ]);

        $this->assertFalse($partial->isEmpty());
        $this->assertSame([], $partial->departmentIds);
        $this->assertTrue($partial->removeImage);
        $this->assertSame([
            'email' => null,
        ], $partial->toArray());
    }
}
