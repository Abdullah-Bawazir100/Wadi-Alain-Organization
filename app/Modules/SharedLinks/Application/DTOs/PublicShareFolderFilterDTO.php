<?php

namespace App\Modules\SharedLinks\Application\DTOs;

final readonly class PublicShareFolderFilterDTO
{
    public function __construct(
        public ?string $search = null,
        public int $perPage = 15,
        public int $page = 1,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $search = isset($data['search']) && is_string($data['search']) && trim($data['search']) !== ''
            ? trim($data['search'])
            : null;

        $perPage = isset($data['per_page']) ? (int) $data['per_page'] : 15;
        $page = isset($data['page']) ? (int) $data['page'] : 1;

        return new self(
            search: $search,
            perPage: min(100, max(1, $perPage)),
            page: max(1, $page),
        );
    }
}
