<?php

namespace Tests\Unit\Users;

use App\Modules\Users\Application\DTOs\UserFilterDTO;
use PHPUnit\Framework\TestCase;

class UserFilterDTOTest extends TestCase
{
    public function test_user_filter_dto_applies_defaults_and_clamps_per_page(): void
    {
        $default = UserFilterDTO::fromArray([]);

        $this->assertSame(UserFilterDTO::STATUS_ALL, $default->status);
        $this->assertNull($default->departmentId);
        $this->assertNull($default->search);
        $this->assertSame(15, $default->perPage);

        $custom = UserFilterDTO::fromArray([
            'status' => 'active',
            'department_id' => '4',
            'search' => '  أحمد  ',
            'per_page' => 250,
        ]);

        $this->assertSame('active', $custom->status);
        $this->assertSame(4, $custom->departmentId);
        $this->assertSame('أحمد', $custom->search);
        $this->assertSame(100, $custom->perPage);
    }
}
