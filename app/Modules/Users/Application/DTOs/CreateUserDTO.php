<?php

namespace App\Modules\Users\Application\DTOs;

final readonly class CreateUserDTO
{
    /**
     * @param  list<int>  $departmentIds
     */
    public function __construct(
        public string $name,
        public string $phone,
        public ?string $email = null,
        public array $departmentIds = [],
        public bool $isActive = true,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $departmentIds = [];

        if (isset($data['department_ids']) && is_array($data['department_ids'])) {
            $departmentIds = array_values(array_unique(array_map('intval', $data['department_ids'])));
        } elseif (isset($data['department_id']) && $data['department_id'] !== '') {
            $departmentIds = [(int) $data['department_id']];
        }

        return new self(
            name: trim((string) $data['name']),
            phone: trim((string) $data['phone']),
            email: isset($data['email']) && trim((string) $data['email']) !== ''
                ? trim((string) $data['email'])
                : null,
            departmentIds: $departmentIds,
            isActive: (bool) ($data['is_active'] ?? true),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(string $defaultPassword): array
    {
        return [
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
