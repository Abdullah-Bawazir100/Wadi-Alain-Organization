<?php

namespace App\Modules\Users\Application\DTOs;

use Illuminate\Http\UploadedFile;

final readonly class UpdateUserDTO
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $departmentIds
     * @param  list<int>|null  $roleIds
     */
    private function __construct(
        private array $attributes,
        public ?array $departmentIds = null,
        public ?UploadedFile $image = null,
        public bool $removeImage = false,
        public ?array $roleIds = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $attributes = [];
        $departmentIds = null;
        $roleIds = null;

        if (array_key_exists('name', $data)) {
            $attributes['name'] = trim((string) $data['name']);
        }

        $providedUserName = array_key_exists('user_name', $data) && $data['user_name'] !== null
            ? trim((string) $data['user_name'])
            : null;

        if (array_key_exists('phone', $data)) {
            $phone = trim((string) $data['phone']);
            $attributes['phone'] = $phone;
            $attributes['user_name'] = ($providedUserName !== null && $providedUserName !== '')
                ? $providedUserName
                : $phone;
        } elseif ($providedUserName !== null && $providedUserName !== '') {
            $attributes['user_name'] = $providedUserName;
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

        if (array_key_exists('role_ids', $data)) {
            $roleIds = is_array($data['role_ids'])
                ? array_values(array_unique(array_map('intval', $data['role_ids'])))
                : [];
        }

        $image = ($data['image'] ?? null) instanceof UploadedFile ? $data['image'] : null;
        $removeImage = false;

        if ($image === null) {
            if (! empty($data['remove_image'])) {
                $removeImage = true;
            } elseif (array_key_exists('image', $data) && $data['image'] === null) {
                $removeImage = true;
            }
        }

        return new self($attributes, $departmentIds, $image, $removeImage, $roleIds);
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
            && $this->departmentIds === null
            && $this->image === null
            && ! $this->removeImage
            && $this->roleIds === null;
    }
}
