<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class CreateFolderDTO
{
    public function __construct(
        public string $name,
        public ?int $departmentId = null,
        public ?int $parentId = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: trim((string) $data['name']),
            departmentId: isset($data['department_id']) && $data['department_id'] !== ''
                ? (int) $data['department_id']
                : null,
            parentId: isset($data['parent_id']) && $data['parent_id'] !== ''
                ? (int) $data['parent_id']
                : null,
        );
    }
}
