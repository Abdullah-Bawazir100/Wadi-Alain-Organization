<?php

namespace App\Modules\Auth\Application\Actions;

use App\Models\User;
use App\Modules\Auth\Application\DTOs\LogoutDTO;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;

class LogoutAction
{
    public function __construct(
        private readonly AuthRepositoryInterface $authRepository,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    public function execute(User $user, LogoutDTO $dto): void
    {
        if ($dto->allDevices) {
            $this->authRepository->revokeAllTokens($user);
        } else {
            $this->authRepository->revokeCurrentToken($user);
        }

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'auth',
            event: ActivityEvent::LOGGED_OUT->value,
            description: $dto->allDevices
                ? "قام المستخدم ({$user->name}) بتسجيل الخروج من جميع الأجهزة."
                : "قام المستخدم ({$user->name}) بتسجيل الخروج.",
            subject: $user,
            causer: $user,
            properties: array_filter([
                'all_devices' => $dto->allDevices,
                'ip_address' => $dto->ipAddress,
            ], static fn (mixed $value): bool => $value !== null),
        ));
    }
}
