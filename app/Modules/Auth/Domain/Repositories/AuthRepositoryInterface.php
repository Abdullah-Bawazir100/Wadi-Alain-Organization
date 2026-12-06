<?php

namespace App\Modules\Auth\Domain\Repositories;

use App\Models\User;

interface AuthRepositoryInterface
{
    public function findByIdentifier(string $identifier): ?User;

    public function updateLastLogin(User $user): User;

    public function updatePassword(User $user, string $newPassword, ?string $email = null): User;

    /**
     * @param  list<string>  $abilities
     */
    public function createAccessToken(User $user, string $deviceName, array $abilities = ['*']): string;

    public function revokeCurrentToken(User $user): void;

    public function revokeOtherTokens(User $user): void;

    public function revokeAllTokens(User $user): void;
}
