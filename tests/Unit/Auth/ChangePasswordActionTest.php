<?php

namespace Tests\Unit\Auth;

use App\Models\User;
use App\Modules\Auth\Application\Actions\ChangePasswordAction;
use App\Modules\Auth\Application\DTOs\ChangePasswordDTO;
use App\Modules\Auth\Domain\Exceptions\InvalidCurrentPasswordException;
use App\Modules\Auth\Domain\Exceptions\PasswordReusedException;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use Illuminate\Contracts\Hashing\Hasher;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class ChangePasswordActionTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_change_password_throws_422_when_current_password_is_wrong(): void
    {
        $user = new User;
        $user->setRawAttributes(['name' => 'أحمد', 'password' => 'hashed-old']);

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldNotReceive('updatePassword');

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('check')->once()->with('wrong-old', 'hashed-old')->andReturn(false);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new ChangePasswordAction($repository, $hasher, $logger);

        $this->expectException(InvalidCurrentPasswordException::class);
        $this->expectExceptionCode(422);

        $action->execute($user, new ChangePasswordDTO('wrong-old', 'NewSecret123'));
    }

    public function test_change_password_throws_422_when_new_password_matches_current(): void
    {
        $user = new User;
        $user->setRawAttributes(['name' => 'أحمد', 'password' => 'hashed-old']);

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldNotReceive('updatePassword');

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('check')->twice()->with('SamePass123', 'hashed-old')->andReturn(true);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new ChangePasswordAction($repository, $hasher, $logger);

        $this->expectException(PasswordReusedException::class);
        $this->expectExceptionCode(422);

        $action->execute($user, new ChangePasswordDTO('SamePass123', 'SamePass123'));
    }

    public function test_change_password_updates_password_revokes_tokens_issues_full_token_and_logs_activity(): void
    {
        $user = new User;
        $user->setRawAttributes(['name' => 'أحمد', 'password' => 'hashed-old', 'must_change_password' => true]);

        $updatedUser = new User;
        $updatedUser->setRawAttributes([
            'name' => 'أحمد',
            'email' => 'ahmed@gmail.com',
            'password' => 'hashed-new',
            'must_change_password' => false,
        ]);

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $repository->shouldReceive('updatePassword')
            ->once()
            ->with($user, 'NewSecret123', 'ahmed@gmail.com')
            ->andReturn($updatedUser);
        $repository->shouldReceive('revokeAllTokens')->once()->with($updatedUser);
        $repository->shouldReceive('createAccessToken')->once()->with($updatedUser, 'web', ['*'])->andReturn('full-access-token');

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('check')->once()->with('TempPass12', 'hashed-old')->andReturn(true);
        $hasher->shouldReceive('check')->once()->with('NewSecret123', 'hashed-old')->andReturn(false);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'auth'
                && $dto->event === 'password_changed'
                && $dto->subject === $updatedUser
                && ($dto->properties['email_updated'] ?? null) === true));

        $action = new ChangePasswordAction($repository, $hasher, $logger);
        $result = $action->execute($user, new ChangePasswordDTO('TempPass12', 'NewSecret123', 'ahmed@gmail.com', 'web', '127.0.0.1'));

        $this->assertSame($updatedUser, $result->user);
        $this->assertSame('full-access-token', $result->token);
    }
}
