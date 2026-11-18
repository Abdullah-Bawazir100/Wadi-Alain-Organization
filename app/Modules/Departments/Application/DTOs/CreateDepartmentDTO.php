<?php

namespace App\Modules\Departments\Application\DTOs;

class CreateDepartmentDTO
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $description,
        public readonly bool $isActive
    )
    {}

    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'],
            description: $data['description'] ?? null,
            isActive: $data['isActive'] ?? true
        );
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'isActive' => $this->isActive
        ];
    }

}
