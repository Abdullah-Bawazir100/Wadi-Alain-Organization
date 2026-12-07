<?php

namespace App\Modules\Auth\Application\Actions;

use App\Models\User;
use App\Modules\Auth\Application\DTOs\UpdateProfilePasswordDTO;
use App\Modules\Auth\Domain\Exceptions\PasswordReusedException;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Illuminate\Contracts\Hashing\Hasher;

class UpdateProfilePasswordAction
{
    public function __construct(
        private readonly AuthRepositoryInterface $authRepository,
        private readonly Hasher $hasher,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    /**
     * @throws PasswordReusedException
     */
    public function execute(User $user, UpdateProfilePasswordDTO $dto): User
    {
        $isPasswordResetFlow = $this->isPasswordResetToken($user);

        if (! $isPasswordResetFlow && $this->hasher->check($dto->newPassword, $user->password)) {
            throw new PasswordReusedException;
        }

        $updatedUser = $user->withoutActivityLogging(
            fn () => $this->authRepository->updatePassword($user, $dto->newPassword)
        );

        if ($isPasswordResetFlow) {
            $this->authRepository->revokeAllTokens($user);
        } else {
            $this->authRepository->revokeOtherTokens($user);
        }

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'auth',
            event: ActivityEvent::PASSWORD_CHANGED->value,
            description: $isPasswordResetFlow
                ? "قام المستخدم ({$updatedUser->name}) باستعادة وتحديث كلمة المرور."
                : "قام المستخدم ({$updatedUser->name}) بتحديث كلمة المرور من ملفه الشخصي.",
            subject: $updatedUser,
            causer: $updatedUser,
            properties: array_filter([
                'ip_address' => $dto->ipAddress,
                'source' => $isPasswordResetFlow ? 'forgot_password' : 'profile',
            ], static fn (mixed $value): bool => $value !== null),
        ));

        return $updatedUser;
    }

    public function isPasswordResetToken(User $user): bool
    {
        return $user->currentAccessToken() !== null
            && $user->tokenCan(VerifyPasswordResetOtpAction::RESET_PASSWORD_ABILITY)
            && ! $user->tokenCan('*');
    }
}
