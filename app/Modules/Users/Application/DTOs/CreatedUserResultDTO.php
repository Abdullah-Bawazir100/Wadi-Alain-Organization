<?php

namespace App\Modules\Users\Application\DTOs;

use App\Models\User;

final readonly class CreatedUserResultDTO
{
    public function __construct(
        public User $user,
        public string $temporaryPassword,
        public bool $credentialsEmailQueued = false,
    ) {}
}
