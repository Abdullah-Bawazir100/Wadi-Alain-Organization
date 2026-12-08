<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class FolderFilterDTO
{
    public function __construct(
        public ?int $parentId = null,
        public bool $hasParentFilter = false,
        public ?int $departmentId = null,
        public ?string $search = null,
        public bool $allLevels = false,
        public int $perPage = 15,
        public ?int $excludeFolderId = null,
        /** @var list<int>|null null = unrestricted (Super Admin), otherwise General Folders + these departments only */
        public ?array $accessibleDepartmentIds = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $hasParent = array_key_exists('parent_id', $data);
        $rawParent = $data['parent_id'] ?? null;
        $parentId = ($rawParent !== null && $rawParent !== '') ? (int) $rawParent : null;

        $search = isset($data['search']) && is_string($data['search']) && trim($data['search']) !== ''
            ? trim($data['search'])
            : null;

        $perPage = isset($data['per_page']) ? (int) $data['per_page'] : 15;
        $clampedPerPage = min(100, max(1, $perPage));

        return new self(
            parentId: $parentId,
            hasParentFilter: $hasParent,
            departmentId: isset($data['department_id']) && $data['department_id'] !== ''
                ? (int) $data['department_id']
                : null,
            search: $search,
            allLevels: filter_var($data['all_levels'] ?? false, FILTER_VALIDATE_BOOLEAN),
            perPage: $clampedPerPage,
        );
    }
}
