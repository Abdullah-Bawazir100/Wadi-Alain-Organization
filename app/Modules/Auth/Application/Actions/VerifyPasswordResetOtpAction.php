<?php

namespace App\Modules\Auth\Application\Actions;

use App\Modules\Auth\Application\DTOs\VerifyPasswordResetOtpDTO;
use App\Modules\Auth\Application\DTOs\VerifyPasswordResetOtpResultDTO;
use App\Modules\Auth\Domain\Exceptions\AccountDeactivatedException;
use App\Modules\Auth\Domain\Exceptions\DepartmentDeactivatedException;
use App\Modules\Auth\Domain\Exceptions\EmailNotFoundException;
use App\Modules\Auth\Domain\Exceptions\ExpiredOtpException;
use App\Modules\Auth\Domain\Exceptions\InvalidOtpException;
use App\Modules\Auth\Domain\Exceptions\OtpMaxAttemptsExceededException;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Modules\Auth\Domain\Services\UserDepartmentAccessGuard;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Hashing\Hasher;

class VerifyPasswordResetOtpAction
{
    public const RESET_PASSWORD_ABILITY = 'auth:reset-password';

    public const RESET_TOKEN_NAME = 'password-reset';

    public function __construct(
        private readonly AuthRepositoryInterface $authRepository,
        private readonly Hasher $hasher,
        private readonly UserDepartmentAccessGuard $userDepartmentAccessGuard = new UserDepartmentAccessGuard,
    ) {}

    /**
     * @throws EmailNotFoundException
     * @throws AccountDeactivatedException
     * @throws DepartmentDeactivatedException
     * @throws InvalidOtpException
     * @throws ExpiredOtpException
     * @throws OtpMaxAttemptsExceededException
     */
    public function execute(VerifyPasswordResetOtpDTO $dto): VerifyPasswordResetOtpResultDTO
    {
        $user = $this->authRepository->findByEmail($dto->email);

        if ($user === null || $user->email === null) {
            throw new EmailNotFoundException;
        }

        if (! $user->is_active) {
            throw new AccountDeactivatedException;
        }

        $this->userDepartmentAccessGuard->assertHasActiveDepartmentAccess($user);

        $record = $this->authRepository->findPasswordResetOtp($user->email);

        if ($record === null) {
            throw new InvalidOtpException;
        }

        $now = CarbonImmutable::now();

        if ($record->expiresAt === null || $record->expiresAt->lessThanOrEqualTo($now)) {
            $this->authRepository->deletePasswordResetOtp($user->email);

            throw new ExpiredOtpException;
        }

        $maxAttempts = max(1, $this->configInt('auth.password_reset_otp.max_attempts', 5));

        if ($record->attempts >= $maxAttempts) {
            $this->authRepository->deletePasswordResetOtp($user->email);

            throw new OtpMaxAttemptsExceededException;
        }

        if (! $this->hasher->check($dto->code, $record->hashedToken)) {
            $attempts = $this->authRepository->incrementPasswordResetOtpAttempts($user->email);

            if ($attempts >= $maxAttempts) {
                $this->authRepository->deletePasswordResetOtp($user->email);

                throw new OtpMaxAttemptsExceededException;
            }

            throw new InvalidOtpException(remainingAttempts: max(0, $maxAttempts - $attempts));
        }

        $this->authRepository->deletePasswordResetOtp($user->email);
        $this->authRepository->revokeTokensByName($user, self::RESET_TOKEN_NAME);

        $ttlMinutes = max(1, $this->configInt('auth.password_reset_otp.reset_token_ttl_minutes', 10));
        $expiresAt = $now->addMinutes($ttlMinutes);

        $resetToken = $this->authRepository->createAccessToken(
            user: $user,
            deviceName: self::RESET_TOKEN_NAME,
            abilities: [self::RESET_PASSWORD_ABILITY],
            expiresAt: $expiresAt,
        );

        return new VerifyPasswordResetOtpResultDTO(
            resetToken: $resetToken,
            expiresInSeconds: $ttlMinutes * 60,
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
