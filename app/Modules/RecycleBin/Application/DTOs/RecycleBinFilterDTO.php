<?php

namespace App\Modules\RecycleBin\Application\DTOs;

final readonly class RecycleBinFilterDTO
{
    public const TYPE_ALL = 'all';

    public const TYPE_FOLDERS = 'folders';

    public const TYPE_FILES = 'files';

    /**
     * @param  list<int>|null  $accessibleDepartmentIds
     */
    public function __construct(
        public string $type = self::TYPE_ALL,
        public ?int $departmentId = null,
        public ?string $search = null,
        public int $perPage = 15,
        public ?array $accessibleDepartmentIds = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $rawType = isset($data['type']) && is_string($data['type']) ? strtolower(trim($data['type'])) : self::TYPE_ALL;
        $type = in_array($rawType, [self::TYPE_ALL, self::TYPE_FOLDERS, self::TYPE_FILES], true)
            ? $rawType
            : self::TYPE_ALL;

        $search = isset($data['search']) && is_string($data['search']) && trim($data['search']) !== ''
            ? trim($data['search'])
            : null;

        $perPage = isset($data['per_page']) ? (int) $data['per_page'] : 15;

        return new self(
            type: $type,
            departmentId: isset($data['department_id']) && $data['department_id'] !== ''
                ? (int) $data['department_id']
                : null,
            search: $search,
            perPage: min(100, max(1, $perPage)),
        );
    }

    /**
     * @param  list<int>|null  $accessibleDepartmentIds
     */
    public function withAccessibleDepartmentIds(?array $accessibleDepartmentIds): self
    {
        return new self(
            type: $this->type,
            departmentId: $this->departmentId,
            search: $this->search,
            perPage: $this->perPage,
            accessibleDepartmentIds: $accessibleDepartmentIds,
        );
    }
}
