<?php

namespace App\Modules\Users\Application\DTOs;

final readonly class UpdateUserDTO
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $departmentIds
     */
    private function __construct(
        private array $attributes,
        public ?array $departmentIds = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $attributes = [];
        $departmentIds = null;

        if (array_key_exists('name', $data)) {
            $attributes['name'] = trim((string) $data['name']);
        }

        if (array_key_exists('phone', $data)) {
            $phone = trim((string) $data['phone']);
            $attributes['phone'] = $phone;
            $attributes['user_name'] = $phone;
        }

        if (array_key_exists('email', $data)) {
            $email = $data['email'] !== null ? trim((string) $data['email']) : null;
            $attributes['email'] = $email !== '' ? $email : null;
        }

        if (array_key_exists('department_ids', $data)) {
            $departmentIds = is_array($data['department_ids'])
                ? array_values(array_unique(array_map('intval', $data['department_ids'])))
                : [];
        } elseif (array_key_exists('department_id', $data)) {
            $departmentIds = $data['department_id'] !== null && $data['department_id'] !== ''
                ? [(int) $data['department_id']]
                : [];
        }

        return new self($attributes, $departmentIds);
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
        return $this->attributes === [] && $this->departmentIds === null;
    }
}
