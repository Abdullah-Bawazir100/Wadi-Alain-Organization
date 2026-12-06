<?php

namespace App\Modules\Users\Application\DTOs;

final readonly class UpdateUserDepartmentStatusDTO
{
    public function __construct(
        public int $userId,
        public int $departmentId,
        public bool $active,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            userId: (int) $data['user_id'],
            departmentId: (int) $data['department_id'],
            active: (bool) $data['active'],
        );
    }
}
