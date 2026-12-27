<?php

namespace App\Modules\Auth\Application\Actions;

use App\Models\User;
use App\Modules\Auth\Application\DTOs\UpdateProfileDTO;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Throwable;

class UpdateProfileAction
{
    public function __construct(
        private readonly AuthRepositoryInterface $authRepository,
        private readonly FileStorageInterface $fileStorage,
        private readonly ActivityLoggerInterface $activityLogger,
    ) {}

    public function execute(User $user, UpdateProfileDTO $dto): User
    {
        if ($dto->isEmpty()) {
            if (
                $user->exists
                && (! $user->relationLoaded('departments')
                    || ! $user->relationLoaded('roles')
                    || ! $user->relationLoaded('permissions'))
            ) {
                $user->loadMissing(['departments', 'roles.permissions', 'permissions']);
            }

            return $user;
        }

        $oldImagePath = $user->image;
        $newImagePath = null;
        $payload = $dto->toArray();

        if ($dto->image !== null) {
            $newImagePath = $this->fileStorage->store($dto->image, 'users/images');
            $payload['image'] = $newImagePath;
        } elseif ($dto->removeImage) {
            $payload['image'] = null;
        }

        try {
            $updatedUser = $user->withoutActivityLogging(
                fn () => $this->authRepository->updateProfile($user, $payload)
            );
        } catch (Throwable $exception) {
            if ($newImagePath !== null) {
                $this->fileStorage->delete($newImagePath);
            }

            throw $exception;
        }

        if (
            ($newImagePath !== null || $dto->removeImage)
            && is_string($oldImagePath)
            && $oldImagePath !== ''
            && $oldImagePath !== $newImagePath
        ) {
            $this->fileStorage->delete($oldImagePath);
        }

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'auth',
            event: ActivityEvent::UPDATED->value,
            description: "قام المستخدم ({$updatedUser->name}) بتحديث بيانات ملفه الشخصي.",
            subject: $updatedUser,
            causer: $updatedUser,
            properties: array_filter([
                'ip_address' => $dto->ipAddress,
                'source' => 'profile',
                'updated_fields' => array_keys($payload),
            ], static fn (mixed $value): bool => $value !== null),
        ));

        return $updatedUser;
    }
}
