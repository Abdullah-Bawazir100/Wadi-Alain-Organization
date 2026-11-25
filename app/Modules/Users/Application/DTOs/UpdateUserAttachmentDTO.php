<?php

namespace App\Modules\Users\Application\DTOs;

use Illuminate\Http\UploadedFile;

final readonly class UpdateUserAttachmentDTO
{
    public function __construct(
        public ?string $name = null,
        public ?UploadedFile $file = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: isset($data['name']) && is_string($data['name']) ? trim($data['name']) : null,
            file: isset($data['file']) && $data['file'] instanceof UploadedFile ? $data['file'] : null,
        );
    }
}
