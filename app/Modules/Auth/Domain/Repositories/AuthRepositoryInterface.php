<?php

namespace App\Modules\Auth\Domain\Repositories;

use App\Models\User;
use App\Modules\Auth\Domain\ValueObjects\PasswordResetOtpRecord;
use Carbon\CarbonInterface;
use DateTimeInterface;

interface AuthRepositoryInterface
{
    public function findByIdentifier(string $identifier): ?User;

    public function findByEmail(string $email): ?User;

    public function updateLastLogin(User $user): User;

    public function updatePassword(User $user, string $newPassword, ?string $email = null): User;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateProfile(User $user, array $attributes): User;

    /**
     * @param  list<string>  $abilities
     */
    public function createAccessToken(
        User $user,
        string $deviceName,
        array $abilities = ['*'],
        ?DateTimeInterface $expiresAt = null,
    ): string;

    public function revokeCurrentToken(User $user): void;

    public function revokeOtherTokens(User $user): void;

    public function revokeTokensByName(User $user, string $name): void;

    public function revokeAllTokens(User $user): void;

    public function upsertPasswordResetOtp(string $email, string $hashedCode, CarbonInterface $expiresAt): void;

    public function findPasswordResetOtp(string $email): ?PasswordResetOtpRecord;

    public function incrementPasswordResetOtpAttempts(string $email): int;

    public function deletePasswordResetOtp(string $email): void;
}
