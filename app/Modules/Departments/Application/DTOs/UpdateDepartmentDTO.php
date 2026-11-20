<?php

namespace App\Modules\Departments\Application\DTOs;

final readonly class UpdateDepartmentDTO
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function __construct(
        private array $attributes,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $attributes = [];

        if (array_key_exists('name', $data)) {
            $attributes['name'] = (string) $data['name'];
        }

        if (array_key_exists('description', $data)) {
            $attributes['description'] = $data['description'] !== null
                ? (string) $data['description']
                : null;
        }

        if (array_key_exists('is_active', $data)) {
            $attributes['is_active'] = (bool) $data['is_active'];
        }

        return new self($attributes);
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
        return $this->attributes === [];
    }
}
