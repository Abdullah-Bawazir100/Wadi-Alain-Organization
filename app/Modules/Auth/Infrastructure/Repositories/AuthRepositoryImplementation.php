<?php

namespace App\Modules\Auth\Infrastructure\Repositories;

use App\Models\User;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Modules\Auth\Domain\ValueObjects\PasswordResetOtpRecord;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class AuthRepositoryImplementation implements AuthRepositoryInterface
{
    private const PASSWORD_RESET_TABLE = 'password_reset_tokens';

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

    public function findByEmail(string $email): ?User
    {
        $normalized = strtolower(trim($email));

        return User::query()
            ->with(['departments', 'roles.permissions', 'permissions'])
            ->where('email', $normalized)
            ->first()
            ?? User::query()
                ->with(['departments', 'roles.permissions', 'permissions'])
                ->whereRaw('LOWER(email) = ?', [$normalized])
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
     * @param  array<string, mixed>  $attributes
     */
    public function updateProfile(User $user, array $attributes): User
    {
        $user->forceFill($attributes)->save();

        return $user->refresh()->load(['departments', 'roles.permissions', 'permissions']);
    }

    /**
     * @param  list<string>  $abilities
     */
    public function createAccessToken(
        User $user,
        string $deviceName,
        array $abilities = ['*'],
        ?DateTimeInterface $expiresAt = null,
    ): string {
        return $user->createToken($deviceName, $abilities, $expiresAt)->plainTextToken;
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

    public function revokeTokensByName(User $user, string $name): void
    {
        $user->tokens()->where('name', $name)->delete();
    }

    public function revokeAllTokens(User $user): void
    {
        $user->tokens()->delete();
    }

    public function upsertPasswordResetOtp(string $email, string $hashedCode, CarbonInterface $expiresAt): void
    {
        $normalized = strtolower(trim($email));

        DB::table(self::PASSWORD_RESET_TABLE)->updateOrInsert(
            ['email' => $normalized],
            [
                'token' => $hashedCode,
                'expires_at' => $expiresAt->toDateTimeString(),
                'attempts' => 0,
                'created_at' => now()->toDateTimeString(),
            ]
        );
    }

    public function findPasswordResetOtp(string $email): ?PasswordResetOtpRecord
    {
        $normalized = strtolower(trim($email));

        $row = DB::table(self::PASSWORD_RESET_TABLE)
            ->where('email', $normalized)
            ->first();

        if ($row === null) {
            return null;
        }

        return new PasswordResetOtpRecord(
            email: (string) $row->email,
            hashedToken: (string) $row->token,
            attempts: (int) ($row->attempts ?? 0),
            createdAt: $row->created_at !== null ? CarbonImmutable::parse((string) $row->created_at) : null,
            expiresAt: $row->expires_at !== null ? CarbonImmutable::parse((string) $row->expires_at) : null,
        );
    }

    public function incrementPasswordResetOtpAttempts(string $email): int
    {
        $normalized = strtolower(trim($email));

        DB::table(self::PASSWORD_RESET_TABLE)
            ->where('email', $normalized)
            ->increment('attempts');

        return (int) DB::table(self::PASSWORD_RESET_TABLE)
            ->where('email', $normalized)
            ->value('attempts');
    }

    public function deletePasswordResetOtp(string $email): void
    {
        $normalized = strtolower(trim($email));

        DB::table(self::PASSWORD_RESET_TABLE)
            ->where('email', $normalized)
            ->delete();
    }
}
