<?php

namespace App\Modules\Auth\Infrastructure\Repositories;

use App\Models\User;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use Laravel\Sanctum\PersonalAccessToken;

class AuthRepositoryImplementation implements AuthRepositoryInterface
{
    public function findByIdentifier(string $identifier): ?User
    {
        return User::query()
            ->with(['departments', 'roles.permissions', 'permissions'])
            ->where(static function ($query) use ($identifier): void {
                $query->where('user_name', $identifier)
                    ->orWhere('email', $identifier);
            })
            ->first();
    }

    public function updateLastLogin(User $user): User
    {
        $user->forceFill(['last_login_at' => now()])->save();

        return $user->refresh()->load(['departments', 'roles.permissions', 'permissions']);
    }

    public function updatePassword(User $user, string $newPassword, ?string $email = null): User
    {
        $attributes = [
            'password' => $newPassword,
            'must_change_password' => false,
        ];

        if ($email !== null) {
            $attributes['email'] = $email;
        }

        $user->forceFill($attributes)->save();

        return $user->refresh()->load(['departments', 'roles.permissions', 'permissions']);
    }

    /**
     * @param  list<string>  $abilities
     */
    public function createAccessToken(User $user, string $deviceName, array $abilities = ['*']): string
    {
        return $user->createToken($deviceName, $abilities)->plainTextToken;
    }

    public function revokeCurrentToken(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    public function revokeOtherTokens(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $user->tokens()->whereKeyNot($token->getKey())->delete();
        }
    }

    public function revokeAllTokens(User $user): void
    {
        $user->tokens()->delete();
    }
}
