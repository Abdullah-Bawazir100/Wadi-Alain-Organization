<?php

namespace App\Modules\Users\Application\DTOs;

final readonly class CreateUserDTO
{
    public function __construct(
        public string $name,
        public string $phone,
        public ?string $email = null,
        public ?int $departmentId = null,
        public bool $isActive = true,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: trim((string) $data['name']),
            phone: trim((string) $data['phone']),
            email: isset($data['email']) && trim((string) $data['email']) !== ''
                ? trim((string) $data['email'])
                : null,
            departmentId: isset($data['department_id']) ? (int) $data['department_id'] : null,
            isActive: (bool) ($data['is_active'] ?? true),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(string $defaultPassword): array
    {
        return [
            'department_id' => $this->departmentId,
            'name' => $this->name,
            'phone' => $this->phone,
            'user_name' => $this->phone,
            'email' => $this->email,
            'password' => $defaultPassword,
            'is_active' => $this->isActive,
            'must_change_password' => true,
        ];
    }
}
