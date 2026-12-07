<?php

namespace App\Modules\Auth\Application\Actions;

use App\Modules\Auth\Application\DTOs\SendPasswordResetOtpDTO;
use App\Modules\Auth\Application\DTOs\SendPasswordResetOtpResultDTO;
use App\Modules\Auth\Domain\Exceptions\AccountDeactivatedException;
use App\Modules\Auth\Domain\Exceptions\DepartmentDeactivatedException;
use App\Modules\Auth\Domain\Exceptions\EmailNotFoundException;
use App\Modules\Auth\Domain\Exceptions\OtpResendCooldownException;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Modules\Auth\Domain\Services\UserDepartmentAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Mail\Contracts\OtpEmailSenderInterface;
use App\Shared\Mail\DTOs\OtpEmailMessageDTO;
use App\Shared\Mail\Exceptions\OtpDeliveryFailedException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Hashing\Hasher;
use Throwable;

class SendPasswordResetOtpAction
{
    public function __construct(
        private readonly AuthRepositoryInterface $authRepository,
        private readonly OtpEmailSenderInterface $otpEmailSender,
        private readonly Hasher $hasher,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly UserDepartmentAccessGuard $userDepartmentAccessGuard = new UserDepartmentAccessGuard,
    ) {}

    /**
     * @throws EmailNotFoundException
     * @throws AccountDeactivatedException
     * @throws DepartmentDeactivatedException
     * @throws OtpResendCooldownException
     * @throws OtpDeliveryFailedException
     */
    public function execute(SendPasswordResetOtpDTO $dto): SendPasswordResetOtpResultDTO
    {
        $user = $this->authRepository->findByEmail($dto->email);

        if ($user === null || $user->email === null) {
            throw new EmailNotFoundException;
        }

        if (! $user->is_active) {
            throw new AccountDeactivatedException;
        }

        $this->userDepartmentAccessGuard->assertHasActiveDepartmentAccess($user);

        $expiresSeconds = max(30, $this->configInt('auth.password_reset_otp.expires_seconds', 120));
        $cooldownSeconds = max(0, $this->configInt('auth.password_reset_otp.resend_cooldown_seconds', 60));

        $existingOtp = $this->authRepository->findPasswordResetOtp($user->email);
        $now = CarbonImmutable::now();

        if ($cooldownSeconds > 0 && $existingOtp?->createdAt !== null) {
            $availableAt = $existingOtp->createdAt->addSeconds($cooldownSeconds);

            if ($availableAt->greaterThan($now)) {
                $retryAfterSeconds = max(1, $availableAt->getTimestamp() - $now->getTimestamp());

                throw new OtpResendCooldownException($retryAfterSeconds);
            }
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hashedCode = $this->hasher->make($code);
        $expiresAt = $now->addSeconds($expiresSeconds);

        $this->authRepository->upsertPasswordResetOtp($user->email, $hashedCode, $expiresAt);

        try {
            $this->otpEmailSender->send(new OtpEmailMessageDTO(
                recipientEmail: $user->email,
                recipientName: $user->name,
                code: $code,
                expiresInSeconds: $expiresSeconds,
                purpose: 'password_reset',
            ));
        } catch (Throwable $exception) {
            $this->authRepository->deletePasswordResetOtp($user->email);

            throw $exception;
        }

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'auth',
            event: ActivityEvent::PASSWORD_RESET_REQUESTED->value,
            description: $dto->isResend
                ? "تمت إعادة إرسال رمز استعادة كلمة المرور للمستخدم ({$user->name})."
                : "تم إرسال رمز استعادة كلمة المرور للمستخدم ({$user->name}).",
            subject: $user,
            causer: $user,
            properties: array_filter([
                'email' => $user->email,
                'is_resend' => $dto->isResend,
                'ip_address' => $dto->ipAddress,
            ], static fn (mixed $value): bool => $value !== null),
        ));

        return new SendPasswordResetOtpResultDTO(
            email: $user->email,
            code: $code,
            expiresInSeconds: $expiresSeconds,
            resendAfterSeconds: $cooldownSeconds,
        );
    }

    private function configInt(string $key, int $default): int
    {
        if (function_exists('app') && app()->bound('config')) {
            return (int) config($key, $default);
        }

        return $default;
    }
}
