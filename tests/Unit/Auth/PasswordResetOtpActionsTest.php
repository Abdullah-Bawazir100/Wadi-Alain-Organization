<?php

namespace Tests\Unit\Auth;

use App\Models\User;
use App\Modules\Auth\Application\Actions\SendPasswordResetOtpAction;
use App\Modules\Auth\Application\Actions\VerifyPasswordResetOtpAction;
use App\Modules\Auth\Application\DTOs\SendPasswordResetOtpDTO;
use App\Modules\Auth\Application\DTOs\VerifyPasswordResetOtpDTO;
use App\Modules\Auth\Domain\Exceptions\ExpiredOtpException;
use App\Modules\Auth\Domain\Exceptions\OtpMaxAttemptsExceededException;
use App\Modules\Auth\Domain\Exceptions\OtpResendCooldownException;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Modules\Auth\Domain\Services\UserDepartmentAccessGuard;
use App\Modules\Auth\Domain\ValueObjects\PasswordResetOtpRecord;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\Mail\Contracts\OtpEmailSenderInterface;
use App\Shared\Mail\DTOs\OtpEmailMessageDTO;
use App\Shared\Mail\Exceptions\OtpDeliveryFailedException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Contracts\Hashing\Hasher;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class PasswordResetOtpActionsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_otp_email_message_dto_formats_arabic_duration(): void
    {
        $twoMin = new OtpEmailMessageDTO('a@b.com', 'أحمد', '123456', 120);
        $oneMin = new OtpEmailMessageDTO('a@b.com', 'أحمد', '123456', 60);
        $fiveMin = new OtpEmailMessageDTO('a@b.com', 'أحمد', '123456', 300);

        $this->assertSame('دقيقتين', $twoMin->expiresDurationArabic());
        $this->assertSame('دقيقة واحدة', $oneMin->expiresDurationArabic());
        $this->assertSame('5 دقائق', $fiveMin->expiresDurationArabic());
    }

    public function test_send_otp_action_delegates_to_pluggable_sender_interface(): void
    {
        $user = new User;
        $user->forceFill([
            'id' => 10,
            'name' => 'سالم علي',
            'email' => 'salem@example.com',
            'is_active' => true,
        ]);

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $sender = Mockery::mock(OtpEmailSenderInterface::class);
        $hasher = Mockery::mock(Hasher::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $guard = Mockery::mock(UserDepartmentAccessGuard::class);

        $repository->shouldReceive('findByEmail')->once()->with('salem@example.com')->andReturn($user);
        $guard->shouldReceive('assertHasActiveDepartmentAccess')->once()->with($user);
        $repository->shouldReceive('findPasswordResetOtp')->once()->with('salem@example.com')->andReturn(null);

        $capturedCode = null;
        $hasher->shouldReceive('make')
            ->once()
            ->with(Mockery::on(static function (string $code) use (&$capturedCode): bool {
                $capturedCode = $code;

                return preg_match('/^\d{6}$/', $code) === 1;
            }))
            ->andReturn('hashed-otp');

        $repository->shouldReceive('upsertPasswordResetOtp')
            ->once()
            ->with('salem@example.com', 'hashed-otp', Mockery::type(CarbonInterface::class));

        $sender->shouldReceive('send')
            ->once()
            ->with(Mockery::on(static function (OtpEmailMessageDTO $dto) use (&$capturedCode): bool {
                return $dto->recipientEmail === 'salem@example.com'
                    && $dto->recipientName === 'سالم علي'
                    && $dto->code === $capturedCode
                    && $dto->expiresInSeconds === 120
                    && $dto->purpose === 'password_reset';
            }));

        $logger->shouldReceive('record')->once();

        $action = new SendPasswordResetOtpAction($repository, $sender, $hasher, $logger, $guard);
        $result = $action->execute(new SendPasswordResetOtpDTO('salem@example.com', false, '127.0.0.1'));

        $this->assertSame('salem@example.com', $result->email);
        $this->assertSame($capturedCode, $result->code);
        $this->assertSame(120, $result->expiresInSeconds);
        $this->assertSame(60, $result->resendAfterSeconds);
    }

    public function test_send_otp_action_deletes_stored_otp_when_external_sender_fails(): void
    {
        $user = new User;
        $user->forceFill([
            'id' => 11,
            'name' => 'خالد',
            'email' => 'khaled@example.com',
            'is_active' => true,
        ]);

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $sender = Mockery::mock(OtpEmailSenderInterface::class);
        $hasher = Mockery::mock(Hasher::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $guard = Mockery::mock(UserDepartmentAccessGuard::class);

        $repository->shouldReceive('findByEmail')->once()->with('khaled@example.com')->andReturn($user);
        $guard->shouldReceive('assertHasActiveDepartmentAccess')->once()->with($user);
        $repository->shouldReceive('findPasswordResetOtp')->once()->with('khaled@example.com')->andReturn(null);
        $hasher->shouldReceive('make')->once()->andReturn('hashed-otp');
        $repository->shouldReceive('upsertPasswordResetOtp')->once();

        $sender->shouldReceive('send')->once()->andThrow(new OtpDeliveryFailedException);
        $repository->shouldReceive('deletePasswordResetOtp')->once()->with('khaled@example.com');
        $logger->shouldNotReceive('record');

        $action = new SendPasswordResetOtpAction($repository, $sender, $hasher, $logger, $guard);

        $this->expectException(OtpDeliveryFailedException::class);
        $this->expectExceptionCode(503);

        $action->execute(new SendPasswordResetOtpDTO('khaled@example.com'));
    }

    public function test_send_otp_action_enforces_resend_cooldown(): void
    {
        $user = new User;
        $user->forceFill([
            'id' => 12,
            'name' => 'عمر',
            'email' => 'omar@example.com',
            'is_active' => true,
        ]);

        $recentRecord = new PasswordResetOtpRecord(
            email: 'omar@example.com',
            hashedToken: 'hashed',
            attempts: 0,
            createdAt: CarbonImmutable::now()->subSeconds(15),
            expiresAt: CarbonImmutable::now()->addSeconds(105),
        );

        $repository = Mockery::mock(AuthRepositoryInterface::class);
        $sender = Mockery::mock(OtpEmailSenderInterface::class);
        $hasher = Mockery::mock(Hasher::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $guard = Mockery::mock(UserDepartmentAccessGuard::class);

        $repository->shouldReceive('findByEmail')->once()->with('omar@example.com')->andReturn($user);
        $guard->shouldReceive('assertHasActiveDepartmentAccess')->once()->with($user);
        $repository->shouldReceive('findPasswordResetOtp')->once()->with('omar@example.com')->andReturn($recentRecord);
        $sender->shouldNotReceive('send');

        $action = new SendPasswordResetOtpAction($repository, $sender, $hasher, $logger, $guard);

        $this->expectException(OtpResendCooldownException::class);
        $this->expectExceptionCode(429);

        $action->execute(new SendPasswordResetOtpDTO('omar@example.com', true));
    }

    public function test_verify_otp_action_rejects_expired_and_max_attempts_and_issues_restricted_token_on_match(): void
    {
        $user = new User;
        $user->forceFill([
            'id' => 15,
            'name' => 'فهد',
            'email' => 'fahad@example.com',
            'is_active' => true,
        ]);

        // 1. Expired OTP -> deletes record and throws ExpiredOtpException
        $expiredRecord = new PasswordResetOtpRecord(
            email: 'fahad@example.com',
            hashedToken: 'hashed',
            attempts: 0,
            createdAt: CarbonImmutable::now()->subSeconds(130),
            expiresAt: CarbonImmutable::now()->subSecond(),
        );

        $repo1 = Mockery::mock(AuthRepositoryInterface::class);
        $hasher1 = Mockery::mock(Hasher::class);
        $guard = Mockery::mock(UserDepartmentAccessGuard::class);

        $repo1->shouldReceive('findByEmail')->once()->andReturn($user);
        $guard->shouldReceive('assertHasActiveDepartmentAccess')->times(3)->with($user);
        $repo1->shouldReceive('findPasswordResetOtp')->once()->andReturn($expiredRecord);
        $repo1->shouldReceive('deletePasswordResetOtp')->once()->with('fahad@example.com');

        try {
            (new VerifyPasswordResetOtpAction($repo1, $hasher1, $guard))
                ->execute(new VerifyPasswordResetOtpDTO('fahad@example.com', '123456'));
            $this->fail('Expected ExpiredOtpException was not thrown.');
        } catch (ExpiredOtpException $e) {
            $this->assertSame(422, $e->getCode());
        }

        // 2. Wrong code reaching 5th attempt -> deletes record and throws OtpMaxAttemptsExceededException
        $validRecord = new PasswordResetOtpRecord(
            email: 'fahad@example.com',
            hashedToken: 'hashed-otp',
            attempts: 4,
            createdAt: CarbonImmutable::now()->subSeconds(10),
            expiresAt: CarbonImmutable::now()->addSeconds(110),
        );

        $repo2 = Mockery::mock(AuthRepositoryInterface::class);
        $hasher2 = Mockery::mock(Hasher::class);

        $repo2->shouldReceive('findByEmail')->once()->andReturn($user);
        $repo2->shouldReceive('findPasswordResetOtp')->once()->andReturn($validRecord);
        $hasher2->shouldReceive('check')->once()->with('000000', 'hashed-otp')->andReturn(false);
        $repo2->shouldReceive('incrementPasswordResetOtpAttempts')->once()->with('fahad@example.com')->andReturn(5);
        $repo2->shouldReceive('deletePasswordResetOtp')->once()->with('fahad@example.com');

        try {
            (new VerifyPasswordResetOtpAction($repo2, $hasher2, $guard))
                ->execute(new VerifyPasswordResetOtpDTO('fahad@example.com', '000000'));
            $this->fail('Expected OtpMaxAttemptsExceededException was not thrown.');
        } catch (OtpMaxAttemptsExceededException $e) {
            $this->assertSame(429, $e->getCode());
        }

        // 3. Matching code -> deletes OTP, revokes previous reset tokens, issues restricted reset_token
        $freshRecord = new PasswordResetOtpRecord(
            email: 'fahad@example.com',
            hashedToken: 'hashed-otp',
            attempts: 1,
            createdAt: CarbonImmutable::now()->subSeconds(20),
            expiresAt: CarbonImmutable::now()->addSeconds(100),
        );

        $repo3 = Mockery::mock(AuthRepositoryInterface::class);
        $hasher3 = Mockery::mock(Hasher::class);

        $repo3->shouldReceive('findByEmail')->once()->andReturn($user);
        $repo3->shouldReceive('findPasswordResetOtp')->once()->andReturn($freshRecord);
        $hasher3->shouldReceive('check')->once()->with('654321', 'hashed-otp')->andReturn(true);
        $repo3->shouldReceive('deletePasswordResetOtp')->once()->with('fahad@example.com');
        $repo3->shouldReceive('revokeTokensByName')->once()->with($user, 'password-reset');
        $repo3->shouldReceive('createAccessToken')
            ->once()
            ->with(
                $user,
                'password-reset',
                ['auth:reset-password'],
                Mockery::type(DateTimeInterface::class),
            )
            ->andReturn('1|temp-reset-token');

        $result = (new VerifyPasswordResetOtpAction($repo3, $hasher3, $guard))
            ->execute(new VerifyPasswordResetOtpDTO('fahad@example.com', '654321'));

        $this->assertSame('1|temp-reset-token', $result->resetToken);
        $this->assertSame('Bearer', $result->tokenType);
        $this->assertSame(600, $result->expiresInSeconds);
    }
}
