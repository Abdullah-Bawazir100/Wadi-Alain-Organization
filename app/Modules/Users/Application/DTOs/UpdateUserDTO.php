<?php

namespace App\Modules\Users\Application\DTOs;

final readonly class UpdateUserDTO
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

        if (array_key_exists('department_id', $data)) {
            $attributes['department_id'] = $data['department_id'] !== null
                ? (int) $data['department_id']
                : null;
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
