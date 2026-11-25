<?php

namespace App\Modules\Users\Application\DTOs;

use Illuminate\Http\UploadedFile;

final readonly class CreateUserAttachmentDTO
{
    public function __construct(
        public int $userId,
        public string $name,
        public UploadedFile $file,
        public ?int $uploadedBy = null,
    ) {}

    /**
     * @param  array{name: string, file: UploadedFile}  $data
     */
    public static function fromArray(int $userId, array $data, ?int $uploadedBy = null): self
    {
        return new self(
            userId: $userId,
            name: trim($data['name']),
            file: $data['file'],
            uploadedBy: $uploadedBy,
        );
    }
}
