<?php

namespace App\Modules\Auth\Application\DTOs;

use Illuminate\Http\UploadedFile;

final readonly class UpdateProfileDTO
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function __construct(
        private array $attributes,
        public ?UploadedFile $image = null,
        public bool $removeImage = false,
        public ?string $ipAddress = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, ?string $ipAddress = null): self
    {
        $attributes = [];

        if (array_key_exists('name', $data) && is_string($data['name'])) {
            $attributes['name'] = trim($data['name']);
        }

        if (array_key_exists('phone', $data) && is_string($data['phone'])) {
            $attributes['phone'] = trim($data['phone']);
        }

        if (array_key_exists('user_name', $data) && is_string($data['user_name'])) {
            $attributes['user_name'] = trim($data['user_name']);
        }

        if (array_key_exists('email', $data) && is_string($data['email'])) {
            $email = strtolower(trim($data['email']));

            if ($email !== '') {
                $attributes['email'] = $email;
            }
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

        return new self(
            attributes: $attributes,
            image: $image,
            removeImage: $removeImage,
            ipAddress: $ipAddress,
        );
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
            && $this->image === null
            && ! $this->removeImage;
    }
}
