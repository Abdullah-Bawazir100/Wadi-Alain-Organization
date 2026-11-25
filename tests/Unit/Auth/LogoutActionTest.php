<?php

namespace Tests\Unit\Auth;

use App\Models\User;
use App\Modules\Auth\Application\Actions\LogoutAction;
use App\Modules\Auth\Application\DTOs\LogoutDTO;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class LogoutActionTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_logout_revokes_current_token_only_by_default_and_logs_activity(): void
    {
        $user = new User(['name' => 'أحمد']);

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldReceive('revokeCurrentToken')->once()->with($user);
        $repository->shouldNotReceive('revokeAllTokens');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'auth'
                && $dto->event === 'logged_out'
                && $dto->subject === $user
                && $dto->properties['all_devices'] === false));

        $action = new LogoutAction($repository, $logger);
        $action->execute($user, new LogoutDTO(allDevices: false, ipAddress: '127.0.0.1'));
    }

    public function test_logout_all_devices_revokes_all_tokens_and_logs_activity(): void
    {
        $user = new User(['name' => 'أحمد']);

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldReceive('revokeAllTokens')->once()->with($user);
        $repository->shouldNotReceive('revokeCurrentToken');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'auth'
                && $dto->event === 'logged_out'
                && $dto->properties['all_devices'] === true));

        $action = new LogoutAction($repository, $logger);
        $action->execute($user, new LogoutDTO(allDevices: true, ipAddress: '127.0.0.1'));
    }
}
