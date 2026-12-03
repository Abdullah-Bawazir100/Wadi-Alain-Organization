<?php

namespace App\Modules\Identity\Application\DTOs;

final readonly class CreateRoleDTO
{
    /**
     * @param  list<string>  $permissions
     */
    public function __construct(
        public string $name,
        public string $label,
        public ?string $description = null,
        public array $permissions = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $name = trim((string) $data['name']);
        $rawLabel = isset($data['label']) ? trim((string) $data['label']) : '';
        $label = $rawLabel !== '' ? $rawLabel : $name;

        $description = isset($data['description']) && trim((string) $data['description']) !== ''
            ? trim((string) $data['description'])
            : null;

        /** @var list<string> $permissions */
        $permissions = isset($data['permissions']) && is_array($data['permissions'])
            ? array_values(array_unique(array_map('strval', $data['permissions'])))
            : [];

        return new self(
            name: $name,
            label: $label,
            description: $description,
            permissions: $permissions,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'description' => $this->description,
            'is_system' => false,
            'is_template' => true,
        ];
    }
}
