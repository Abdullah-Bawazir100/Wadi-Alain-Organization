<?php

namespace App\Modules\Identity\Application\DTOs;

final readonly class RoleFilterDTO
{
    public function __construct(
        public ?string $search = null,
        public int $perPage = 15,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $search = isset($data['search']) && trim((string) $data['search']) !== ''
            ? trim((string) $data['search'])
            : null;
        $perPage = max(1, min(100, (int) ($data['per_page'] ?? 15)));

        return new self(
            search: $search,
            perPage: $perPage,
        );
    }
}
