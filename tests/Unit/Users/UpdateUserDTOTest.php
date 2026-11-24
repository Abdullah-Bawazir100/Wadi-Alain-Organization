<?php

namespace Tests\Unit\Users;

use App\Modules\Users\Application\DTOs\UpdateUserDTO;
use PHPUnit\Framework\TestCase;

class UpdateUserDTOTest extends TestCase
{
    public function test_update_user_dto_syncs_user_name_when_phone_is_updated(): void
    {
        $dto = UpdateUserDTO::fromArray([
            'name' => '  سالم علي  ',
            'phone' => '  775554433  ',
            'department_id' => 2,
        ]);

        $this->assertFalse($dto->isEmpty());
        $this->assertSame([
            'name' => 'سالم علي',
            'phone' => '775554433',
            'user_name' => '775554433',
            'department_id' => 2,
        ], $dto->toArray());
    }

    public function test_update_user_dto_handles_partial_fields_and_explicit_nulls(): void
    {
        $empty = UpdateUserDTO::fromArray([]);
        $this->assertTrue($empty->isEmpty());
        $this->assertSame([], $empty->toArray());

        $partial = UpdateUserDTO::fromArray([
            'email' => null,
            'department_id' => null,
            'ignored' => 'value',
        ]);

        $this->assertSame([
            'email' => null,
            'department_id' => null,
        ], $partial->toArray());
    }
}
