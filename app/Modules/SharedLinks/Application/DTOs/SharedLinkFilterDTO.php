<?php

namespace App\Modules\SharedLinks\Application\DTOs;

final readonly class SharedLinkFilterDTO
{
    /**
     * @param  list<int>|null  $accessibleDepartmentIds
     */
    public function __construct(
        public ?string $resourceType = null,
        public ?string $status = null,
        public ?int $departmentId = null,
        public ?string $search = null,
        public int $perPage = 15,
        public bool $onlyOwnLinks = true,
        public ?int $actorId = null,
        public ?array $accessibleDepartmentIds = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $rawType = isset($data['resource_type']) && is_string($data['resource_type'])
            ? strtolower(trim($data['resource_type']))
            : null;
        $resourceType = in_array($rawType, ['folder', 'file'], true) ? $rawType : null;

        $rawStatus = isset($data['status']) && is_string($data['status'])
            ? strtolower(trim($data['status']))
            : null;
        $status = in_array($rawStatus, ['active', 'expired', 'revoked'], true) ? $rawStatus : null;

        $search = isset($data['search']) && is_string($data['search']) && trim($data['search']) !== ''
            ? trim($data['search'])
            : null;

        $perPage = isset($data['per_page']) ? (int) $data['per_page'] : 15;

        return new self(
            resourceType: $resourceType,
            status: $status,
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
    public function withScope(
        bool $onlyOwnLinks,
        ?int $actorId,
        ?array $accessibleDepartmentIds,
    ): self {
        return new self(
            resourceType: $this->resourceType,
            status: $this->status,
            departmentId: $this->departmentId,
            search: $this->search,
            perPage: $this->perPage,
            onlyOwnLinks: $onlyOwnLinks,
            actorId: $actorId,
            accessibleDepartmentIds: $accessibleDepartmentIds,
        );
    }
}
