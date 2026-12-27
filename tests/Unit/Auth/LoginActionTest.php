<?php

namespace Tests\Unit\Auth;

use App\Models\Department;
use App\Models\User;
use App\Modules\Auth\Application\Actions\LoginAction;
use App\Modules\Auth\Application\DTOs\LoginDTO;
use App\Modules\Auth\Domain\Exceptions\AccountDeactivatedException;
use App\Modules\Auth\Domain\Exceptions\InvalidCredentialsException;
use App\Modules\Auth\Domain\Exceptions\TooManyLoginAttemptsException;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Modules\Auth\Domain\Services\LoginRateLimiterInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use Illuminate\Contracts\Hashing\Hasher;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class LoginActionTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_login_throws_429_immediately_when_locked(): void
    {
        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldNotReceive('findByIdentifier');

        $hasher = Mockery::mock(Hasher::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);

        $rateLimiter = Mockery::mock(LoginRateLimiterInterface::class);
        $rateLimiter->shouldReceive('isLocked')->once()->with('login:771234567|127.0.0.1')->andReturn(true);
        $rateLimiter->shouldReceive('secondsRemaining')->once()->with('login:771234567|127.0.0.1')->andReturn(600);
        $rateLimiter->shouldReceive('secondsRemaining')->once()->with('login:id:771234567')->andReturn(0);

        $action = new LoginAction($repository, $hasher, $logger, $rateLimiter);

        $this->expectException(TooManyLoginAttemptsException::class);
        $this->expectExceptionCode(429);

        $action->execute(new LoginDTO('771234567', 'password', 'web', '127.0.0.1'));
    }

    public function test_login_throws_401_when_user_not_found_and_records_failed_attempt(): void
    {
        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldReceive('findByIdentifier')->once()->with('unknown')->andReturn(null);

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldNotReceive('check');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $rateLimiter = Mockery::mock(LoginRateLimiterInterface::class);
        $rateLimiter->shouldReceive('isLocked')->twice()->andReturn(false);
        $rateLimiter->shouldReceive('recordFailedAttempt')->twice()->andReturn(4);

        $action = new LoginAction($repository, $hasher, $logger, $rateLimiter);

        $this->expectException(InvalidCredentialsException::class);
        $this->expectExceptionCode(401);

        $action->execute(new LoginDTO('unknown', 'password'));
    }

    public function test_login_locks_and_logs_activity_when_attempts_reach_zero(): void
    {
        $user = new User;
        $user->setRawAttributes(['name' => 'أحمد', 'password' => 'hashed-pass', 'is_active' => true]);

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldReceive('findByIdentifier')->once()->with('771234567')->andReturn($user);

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('check')->once()->with('wrong-pass', 'hashed-pass')->andReturn(false);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'auth' && $dto->event === 'login_locked'));

        $rateLimiter = Mockery::mock(LoginRateLimiterInterface::class);
        $rateLimiter->shouldReceive('isLocked')->twice()->andReturn(false);
        $rateLimiter->shouldReceive('recordFailedAttempt')->twice()->andReturn(0);
        $rateLimiter->shouldReceive('secondsRemaining')->twice()->andReturn(900);

        $action = new LoginAction($repository, $hasher, $logger, $rateLimiter);

        $this->expectException(TooManyLoginAttemptsException::class);
        $this->expectExceptionCode(429);

        $action->execute(new LoginDTO('771234567', 'wrong-pass', 'web', '127.0.0.1'));
    }

    public function test_login_throws_403_when_account_is_deactivated(): void
    {
        $user = new User;
        $user->setRawAttributes(['name' => 'موقف', 'password' => 'hashed-pass', 'is_active' => false]);

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldReceive('findByIdentifier')->once()->with('771234567')->andReturn($user);

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('check')->once()->with('correct-pass', 'hashed-pass')->andReturn(true);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $rateLimiter = Mockery::mock(LoginRateLimiterInterface::class);
        $rateLimiter->shouldReceive('isLocked')->twice()->andReturn(false);

        $action = new LoginAction($repository, $hasher, $logger, $rateLimiter);

        $this->expectException(AccountDeactivatedException::class);
        $this->expectExceptionCode(403);

        $action->execute(new LoginDTO('771234567', 'correct-pass'));
    }

    public function test_login_allows_active_user_even_when_departments_or_pivot_are_deactivated(): void
    {
        $inactiveDept = new Department;
        $inactiveDept->forceFill(['id' => 4, 'name' => 'قسم المبيعات', 'is_active' => false]);
        $inactiveDept->setRelation('pivot', (object) ['is_active' => false]);

        $user = new User;
        $user->exists = true;
        $user->setRawAttributes(['id' => 9, 'name' => 'موظف', 'password' => 'hashed-pass', 'is_active' => true, 'must_change_password' => false]);
        $user->setRelation('roles', collect());
        $user->setRelation('departments', collect([$inactiveDept]));

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldReceive('findByIdentifier')->once()->with('771234567')->andReturn($user);
        $repository->shouldReceive('updateLastLogin')->once()->with($user)->andReturn($user);
        $repository->shouldReceive('createAccessToken')->once()->with($user, 'web', ['*'])->andReturn('token-123');

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('check')->once()->with('correct-pass', 'hashed-pass')->andReturn(true);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')->once();

        $rateLimiter = Mockery::mock(LoginRateLimiterInterface::class);
        $rateLimiter->shouldReceive('isLocked')->twice()->andReturn(false);
        $rateLimiter->shouldReceive('clear')->twice();

        $action = new LoginAction($repository, $hasher, $logger, $rateLimiter);
        $result = $action->execute(new LoginDTO('771234567', 'correct-pass', 'web', '127.0.0.1'));

        $this->assertSame('token-123', $result->token);
    }

    public function test_login_clears_attempts_returns_token_updates_last_login_and_records_activity(): void
    {
        $user = new User;
        $user->setRawAttributes([
            'name' => 'أحمد محمد',
            'password' => 'hashed-pass',
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldReceive('findByIdentifier')->once()->with('771234567')->andReturn($user);
        $repository->shouldReceive('updateLastLogin')->once()->with($user)->andReturn($user);
        $repository->shouldReceive('createAccessToken')
            ->once()
            ->with($user, 'web', [LoginAction::CHANGE_PASSWORD_ABILITY])
            ->andReturn('plain-sanctum-token');

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('check')->once()->with('correct-pass', 'hashed-pass')->andReturn(true);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'auth'
                && $dto->event === 'logged_in'
                && $dto->subject === $user
                && $dto->causer === $user));

        $rateLimiter = Mockery::mock(LoginRateLimiterInterface::class);
        $rateLimiter->shouldReceive('isLocked')->once()->with('login:771234567|127.0.0.1')->andReturn(false);
        $rateLimiter->shouldReceive('isLocked')->once()->with('login:id:771234567')->andReturn(false);
        $rateLimiter->shouldReceive('clear')->once()->with('login:771234567|127.0.0.1');
        $rateLimiter->shouldReceive('clear')->once()->with('login:id:771234567');

        $action = new LoginAction($repository, $hasher, $logger, $rateLimiter);
        $result = $action->execute(new LoginDTO('771234567', 'correct-pass', 'web', '127.0.0.1'));

        $this->assertSame($user, $result->user);
        $this->assertSame('plain-sanctum-token', $result->token);
        $this->assertSame('Bearer', $result->tokenType);
    }
}
