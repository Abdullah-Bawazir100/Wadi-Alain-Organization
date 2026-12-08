<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class FileFilterDTO
{
    public function __construct(
        public ?int $folderId = null,
        public ?int $departmentId = null,
        public ?string $status = null,
        public ?string $extension = null,
        public ?string $search = null,
        public int $perPage = 15,
        /** @var list<int>|null null = unrestricted (Super Admin), otherwise files in General Folders + these departments only */
        public ?array $accessibleDepartmentIds = null,
    ) {}

    /**
     * @param  list<int>|null  $accessibleDepartmentIds
     */
    public function withAccessibleDepartmentIds(?array $accessibleDepartmentIds): self
    {
        return new self(
            folderId: $this->folderId,
            departmentId: $this->departmentId,
            status: $this->status,
            extension: $this->extension,
            search: $this->search,
            perPage: $this->perPage,
            accessibleDepartmentIds: $accessibleDepartmentIds,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $search = isset($data['search']) && is_string($data['search']) && trim($data['search']) !== ''
            ? trim($data['search'])
            : null;

        $status = isset($data['status']) && is_string($data['status']) && trim($data['status']) !== ''
            ? strtolower(trim($data['status']))
            : null;

        $extension = isset($data['extension']) && is_string($data['extension']) && trim($data['extension']) !== ''
            ? ltrim(strtolower(trim($data['extension'])), '.')
            : null;

        $perPage = isset($data['per_page']) ? (int) $data['per_page'] : 15;
        $clampedPerPage = min(100, max(1, $perPage));

        return new self(
            folderId: isset($data['folder_id']) && $data['folder_id'] !== ''
                ? (int) $data['folder_id']
                : null,
            departmentId: isset($data['department_id']) && $data['department_id'] !== ''
                ? (int) $data['department_id']
                : null,
            status: $status,
            extension: $extension,
            search: $search,
            perPage: $clampedPerPage,
        );
    }
}
