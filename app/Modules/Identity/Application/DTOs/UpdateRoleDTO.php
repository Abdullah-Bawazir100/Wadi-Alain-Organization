<?php

namespace App\Modules\Identity\Application\DTOs;

final readonly class UpdateRoleDTO
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>|null  $permissions
     * @param  list<string>|null  $addPermissions
     * @param  list<string>|null  $removePermissions
     */
    private function __construct(
        private array $attributes,
        public ?array $permissions = null,
        public ?array $addPermissions = null,
        public ?array $removePermissions = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $attributes = [];
        $permissions = null;
        $addPermissions = null;
        $removePermissions = null;

        if (array_key_exists('name', $data)) {
            $attributes['name'] = trim((string) $data['name']);
        }

        if (array_key_exists('label', $data)) {
            $label = $data['label'] !== null ? trim((string) $data['label']) : null;
            $attributes['label'] = $label !== '' ? $label : null;
        }

        if (array_key_exists('description', $data)) {
            $description = $data['description'] !== null ? trim((string) $data['description']) : null;
            $attributes['description'] = $description !== '' ? $description : null;
        }

        if (array_key_exists('permissions', $data) && is_array($data['permissions'])) {
            /** @var list<string> $permissions */
            $permissions = array_values(array_unique(array_map('strval', $data['permissions'])));
        }

        if (array_key_exists('add_permissions', $data) && is_array($data['add_permissions'])) {
            /** @var list<string> $addPermissions */
            $addPermissions = array_values(array_unique(array_map('strval', $data['add_permissions'])));
        }

        if (array_key_exists('remove_permissions', $data) && is_array($data['remove_permissions'])) {
            /** @var list<string> $removePermissions */
            $removePermissions = array_values(array_unique(array_map('strval', $data['remove_permissions'])));
        }

        return new self($attributes, $permissions, $addPermissions, $removePermissions);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->attributes;
    }

    public function isEmpty(): bool
    {
        return $this->attributes === []
            && $this->permissions === null
            && $this->addPermissions === null
            && $this->removePermissions === null;
    }
}
