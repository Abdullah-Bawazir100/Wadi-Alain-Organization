<?php

namespace App\Modules\Auth\Application\DTOs;

use App\Models\User;

final readonly class LoginResultDTO
{
    public function __construct(
        public User $user,
        public string $token,
        public string $tokenType = 'Bearer',
    ) {}
}
