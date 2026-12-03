<?php

namespace App\Modules\Users\Application\DTOs;

final readonly class UserFilterDTO
{
    public const STATUS_ALL = 'all';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    /**
     * @param  list<int>|null  $allowedDepartmentIds
     */
    public function __construct(
        public string $status = self::STATUS_ALL,
        public ?int $departmentId = null,
        public ?string $search = null,
        public int $perPage = 15,
        public ?array $allowedDepartmentIds = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $status = (string) ($data['status'] ?? self::STATUS_ALL);
        $departmentId = isset($data['department_id']) ? (int) $data['department_id'] : null;
        $search = isset($data['search']) && trim((string) $data['search']) !== ''
            ? trim((string) $data['search'])
            : null;
        $perPage = max(1, min(100, (int) ($data['per_page'] ?? 15)));
        $allowedDepartmentIds = array_key_exists('allowed_department_ids', $data) && is_array($data['allowed_department_ids'])
            ? array_values(array_unique(array_map('intval', $data['allowed_department_ids'])))
            : null;

        return new self(
            status: $status,
            departmentId: $departmentId,
            search: $search,
            perPage: $perPage,
            allowedDepartmentIds: $allowedDepartmentIds,
        );
    }
}
