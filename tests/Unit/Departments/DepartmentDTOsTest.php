<?php

namespace Tests\Unit\Departments;

use App\Modules\Departments\Application\DTOs\CreateDepartmentDTO;
use App\Modules\Departments\Application\DTOs\DepartmentFilterDTO;
use App\Modules\Departments\Application\DTOs\DepartmentStatsDTO;
use App\Modules\Departments\Application\DTOs\UpdateDepartmentDTO;
use PHPUnit\Framework\TestCase;

class DepartmentDTOsTest extends TestCase
{
    public function test_create_department_dto_applies_defaults_and_serializes(): void
    {
        $dto = CreateDepartmentDTO::fromArray(['name' => 'قسم التقنية']);

        $this->assertSame('قسم التقنية', $dto->name);
        $this->assertNull($dto->description);
        $this->assertTrue($dto->isActive);
        $this->assertSame([
            'name' => 'قسم التقنية',
            'description' => null,
            'is_active' => true,
        ], $dto->toArray());
    }

    public function test_update_department_dto_preserves_only_provided_fields_and_explicit_null(): void
    {
        $emptyDto = UpdateDepartmentDTO::fromArray([]);
        $this->assertTrue($emptyDto->isEmpty());
        $this->assertSame([], $emptyDto->toArray());

        $partialDto = UpdateDepartmentDTO::fromArray([
            'description' => null,
            'is_active' => 0,
            'ignored_field' => 'should_not_exist',
        ]);

        $this->assertFalse($partialDto->isEmpty());
        $this->assertSame([
            'description' => null,
            'is_active' => false,
        ], $partialDto->toArray());
    }

    public function test_department_filter_dto_normalizes_search_and_clamps_per_page(): void
    {
        $defaultFilter = DepartmentFilterDTO::fromArray([]);
        $this->assertSame(DepartmentFilterDTO::STATUS_ACTIVE, $defaultFilter->status);
        $this->assertNull($defaultFilter->search);
        $this->assertSame(15, $defaultFilter->perPage);

        $customFilter = DepartmentFilterDTO::fromArray([
            'status' => 'all',
            'search' => '   ',
            'per_page' => 500,
        ]);
        $this->assertSame('all', $customFilter->status);
        $this->assertNull($customFilter->search);
        $this->assertSame(100, $customFilter->perPage);

        $minFilter = DepartmentFilterDTO::fromArray(['per_page' => 0]);
        $this->assertSame(1, $minFilter->perPage);
    }

    public function test_department_stats_dto_serializes_to_snake_case(): void
    {
        $dto = new DepartmentStatsDTO(total: 10, active: 7, inactive: 3);

        $this->assertSame([
            'departments_count' => 10,
            'active_departments_count' => 7,
            'inactive_departments_count' => 3,
        ], $dto->toArray());
    }
}
