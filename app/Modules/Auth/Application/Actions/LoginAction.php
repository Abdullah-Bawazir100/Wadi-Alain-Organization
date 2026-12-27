<?php

namespace App\Modules\Auth\Application\Actions;

use App\Modules\Auth\Application\DTOs\LoginDTO;
use App\Modules\Auth\Application\DTOs\LoginResultDTO;
use App\Modules\Auth\Domain\Exceptions\AccountDeactivatedException;
use App\Modules\Auth\Domain\Exceptions\DepartmentDeactivatedException;
use App\Modules\Auth\Domain\Exceptions\InvalidCredentialsException;
use App\Modules\Auth\Domain\Exceptions\TooManyLoginAttemptsException;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Modules\Auth\Domain\Services\LoginRateLimiterInterface;
use App\Modules\Auth\Domain\Services\UserDepartmentAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Illuminate\Contracts\Hashing\Hasher;

class LoginAction
{
    public const CHANGE_PASSWORD_ABILITY = 'auth:change-password';

    public function __construct(
        private readonly AuthRepositoryInterface $authRepository,
        private readonly Hasher $hasher,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly LoginRateLimiterInterface $loginRateLimiter,
        private readonly UserDepartmentAccessGuard $userDepartmentAccessGuard = new UserDepartmentAccessGuard,
    ) {}

    /**
     * @throws TooManyLoginAttemptsException
     * @throws InvalidCredentialsException
     * @throws AccountDeactivatedException
     * @throws DepartmentDeactivatedException
     */
    public function execute(LoginDTO $dto): LoginResultDTO
    {
        $throttleKey = $this->throttleKey($dto);
        $identifierKey = $this->identifierThrottleKey($dto);

        if ($this->loginRateLimiter->isLocked($throttleKey) || $this->loginRateLimiter->isLocked($identifierKey)) {
            $retryAfter = max(
                $this->loginRateLimiter->secondsRemaining($throttleKey),
                $this->loginRateLimiter->secondsRemaining($identifierKey),
            );

            throw new TooManyLoginAttemptsException($retryAfter);
        }

        $user = $this->authRepository->findByIdentifier($dto->identifier);

        if (! $user || ! $this->hasher->check($dto->password, $user->password)) {
            $remainingIp = $this->loginRateLimiter->recordFailedAttempt($throttleKey);
            $remainingIdentifier = $this->loginRateLimiter->recordFailedAttempt($identifierKey);
            $remainingAttempts = min($remainingIp, $remainingIdentifier);

            if ($remainingAttempts === 0) {
                $retryAfterSeconds = max(
                    $this->loginRateLimiter->secondsRemaining($throttleKey),
                    $this->loginRateLimiter->secondsRemaining($identifierKey),
                );

                $this->activityLogger->record(new RecordActivityDTO(
                    logName: 'auth',
                    event: ActivityEvent::LOGIN_LOCKED->value,
                    description: "تم إقفال تسجيل الدخول مؤقتاً للمعرف ({$dto->identifier}) بسبب تكرار المحاولات الخاطئة.",
                    subject: $user,
                    causer: $user,
                    properties: array_filter([
                        'identifier' => $dto->identifier,
                        'ip_address' => $dto->ipAddress,
                        'retry_after_seconds' => $retryAfterSeconds,
                    ], static fn (mixed $value): bool => $value !== null),
                ));

                throw new TooManyLoginAttemptsException($retryAfterSeconds);
            }

            throw new InvalidCredentialsException(remainingAttempts: $remainingAttempts);
        }

        if (! $user->is_active) {
            throw new AccountDeactivatedException;
        }

        $this->userDepartmentAccessGuard->assertHasActiveDepartmentAccess($user);

        $this->loginRateLimiter->clear($throttleKey);
        $this->loginRateLimiter->clear($identifierKey);

        $user = $user->withoutActivityLogging(
            fn () => $this->authRepository->updateLastLogin($user)
        );

        $abilities = $user->must_change_password
            ? [self::CHANGE_PASSWORD_ABILITY]
            : ['*'];

        $token = $this->authRepository->createAccessToken($user, $dto->deviceName, $abilities);

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'auth',
            event: ActivityEvent::LOGGED_IN->value,
            description: "قام المستخدم ({$user->name}) بتسجيل الدخول.",
            subject: $user,
            causer: $user,
            properties: array_filter([
                'device_name' => $dto->deviceName,
                'ip_address' => $dto->ipAddress,
                'must_change_password' => (bool) $user->must_change_password,
            ], static fn (mixed $value): bool => $value !== null),
        ));

        return new LoginResultDTO(
            user: $user,
            token: $token,
        );
    }

    private function throttleKey(LoginDTO $dto): string
    {
        return sprintf(
            'login:%s|%s',
            strtolower($dto->identifier),
            $dto->ipAddress ?? 'unknown'
        );
    }

    private function identifierThrottleKey(LoginDTO $dto): string
    {
        return sprintf('login:id:%s', strtolower($dto->identifier));
    }
}
