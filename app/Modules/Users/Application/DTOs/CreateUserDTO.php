<?php

namespace App\Modules\Users\Application\DTOs;

use Illuminate\Http\UploadedFile;

final readonly class CreateUserDTO
{
    /**
     * @param  list<int>  $departmentIds
     * @param  list<int>  $roleIds
     */
    public function __construct(
        public string $name,
        public string $phone,
        public ?string $email = null,
        public array $departmentIds = [],
        public bool $isActive = true,
        public ?UploadedFile $image = null,
        public array $roleIds = [],
        public ?string $userName = null,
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

        $roleIds = isset($data['role_ids']) && is_array($data['role_ids'])
            ? array_values(array_unique(array_map('intval', $data['role_ids'])))
            : [];

        $phone = trim((string) $data['phone']);
        $rawUserName = isset($data['user_name']) ? trim((string) $data['user_name']) : '';
        $userName = $rawUserName !== '' ? $rawUserName : $phone;

        return new self(
            name: trim((string) $data['name']),
            phone: $phone,
            email: isset($data['email']) && trim((string) $data['email']) !== ''
                ? trim((string) $data['email'])
                : null,
            departmentIds: $departmentIds,
            isActive: (bool) ($data['is_active'] ?? true),
            image: ($data['image'] ?? null) instanceof UploadedFile ? $data['image'] : null,
            roleIds: $roleIds,
            userName: $userName,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(string $defaultPassword, ?string $imagePath = null): array
    {
        return [
            'name' => $this->name,
            'phone' => $this->phone,
            'user_name' => ($this->userName !== null && $this->userName !== '') ? $this->userName : $this->phone,
            'email' => $this->email,
            'image' => $imagePath,
            'password' => $defaultPassword,
            'is_active' => $this->isActive,
            'must_change_password' => true,
        ];
    }
}
