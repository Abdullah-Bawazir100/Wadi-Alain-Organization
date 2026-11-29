<?php

namespace App\Modules\Auth\Application\Actions;

use App\Models\User;
use App\Modules\Auth\Application\DTOs\ChangePasswordDTO;
use App\Modules\Auth\Application\DTOs\LoginResultDTO;
use App\Modules\Auth\Domain\Exceptions\InvalidCurrentPasswordException;
use App\Modules\Auth\Domain\Exceptions\PasswordReusedException;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Illuminate\Contracts\Hashing\Hasher;

class ChangePasswordAction
{
    public function __construct(
        private readonly AuthRepositoryInterface $authRepository,
        private readonly Hasher $hasher,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    /**
     * @throws InvalidCurrentPasswordException
     * @throws PasswordReusedException
     */
    public function execute(User $user, ChangePasswordDTO $dto): LoginResultDTO
    {
        if (! $this->hasher->check($dto->currentPassword, $user->password)) {
            throw new InvalidCurrentPasswordException;
        }

        if ($this->hasher->check($dto->newPassword, $user->password)) {
            throw new PasswordReusedException;
        }

        $updatedUser = $user->withoutActivityLogging(
            fn () => $this->authRepository->updatePassword($user, $dto->newPassword, $dto->email)
        );

        $this->authRepository->revokeAllTokens($updatedUser);
        $token = $this->authRepository->createAccessToken($updatedUser, $dto->deviceName, ['*']);

        $description = $dto->email !== null
            ? "قام المستخدم ({$updatedUser->name}) بتغيير كلمة المرور وتحديث البريد الإلكتروني."
            : "قام المستخدم ({$updatedUser->name}) بتغيير كلمة المرور.";

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'auth',
            event: ActivityEvent::PASSWORD_CHANGED->value,
            description: $description,
            subject: $updatedUser,
            causer: $updatedUser,
            properties: array_filter([
                'device_name' => $dto->deviceName,
                'ip_address' => $dto->ipAddress,
                'email_updated' => $dto->email !== null ? true : null,
            ], static fn (mixed $value): bool => $value !== null),
        ));

        return new LoginResultDTO(
            user: $updatedUser,
            token: $token,
        );
    }
}
