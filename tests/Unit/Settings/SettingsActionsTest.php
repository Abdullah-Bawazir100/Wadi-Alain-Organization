<?php

namespace Tests\Unit\Settings;

use App\Models\User;
use App\Modules\Settings\Application\Actions\GetSystemSettingsAction;
use App\Modules\Settings\Application\Actions\UpdateSystemSettingsAction;
use App\Modules\Settings\Application\DTOs\UpdateSystemSettingsDTO;
use App\Modules\Settings\Domain\Repositories\SettingRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class SettingsActionsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_get_system_settings_returns_defaults_when_repository_is_empty(): void
    {
        $repository = Mockery::mock(SettingRepositoryInterface::class);
        $repository->shouldReceive('getAllKeyValues')->once()->andReturn([]);

        $settings = (new GetSystemSettingsAction($repository))->execute();

        $this->assertSame(8, $settings->passwordMinLength);
        $this->assertSame(5, $settings->loginMaxAttempts);
        $this->assertSame(15, $settings->loginLockoutMinutes);
    }

    public function test_update_system_settings_upserts_only_provided_keys_invalidates_cache_and_logs_changes(): void
    {
        $actor = new User;
        $actor->forceFill(['id' => 1, 'name' => 'المدير العام']);

        $repository = Mockery::mock(SettingRepositoryInterface::class);
        $repository->shouldReceive('getAllKeyValues')
            ->once()
            ->andReturn([
                'password_min_length' => '8',
                'login_max_attempts' => '5',
                'login_lockout_minutes' => '15',
            ]);

        $repository->shouldReceive('upsertMany')
            ->once()
            ->with([
                'password_min_length' => ['value' => '10', 'group' => 'security'],
                'login_max_attempts' => ['value' => '5', 'group' => 'security'],
            ], 1);

        $repository->shouldReceive('getAllKeyValues')
            ->once()
            ->andReturn([
                'password_min_length' => '10',
                'login_max_attempts' => '5',
                'login_lockout_minutes' => '15',
            ]);

        $cacheInvalidator = Mockery::mock(ResponseCacheInvalidatorInterface::class);
        $cacheInvalidator->shouldReceive('clear')->once();

        $activityLogger = Mockery::mock(ActivityLoggerInterface::class);
        $activityLogger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(static function (RecordActivityDTO $dto): bool {
                return $dto->logName === 'settings'
                    && $dto->event === 'updated'
                    && $dto->properties['old'] === ['password_min_length' => 8]
                    && $dto->properties['new'] === ['password_min_length' => 10];
            }));

        $getAction = new GetSystemSettingsAction($repository);
        $updateAction = new UpdateSystemSettingsAction(
            $repository,
            $getAction,
            $activityLogger,
            $cacheInvalidator
        );

        $updated = $updateAction->execute(
            UpdateSystemSettingsDTO::fromArray([
                'password_min_length' => 10,
                'login_max_attempts' => 5,
            ]),
            $actor
        );

        $this->assertSame(10, $updated->passwordMinLength);
        $this->assertSame(5, $updated->loginMaxAttempts);
        $this->assertSame(15, $updated->loginLockoutMinutes);
    }
}
