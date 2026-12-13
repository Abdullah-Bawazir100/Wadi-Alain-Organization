<?php

namespace Tests\Feature\Auth;

use App\Models\Department;
use App\Models\User;
use App\Shared\Mail\Contracts\OtpEmailSenderInterface;
use App\Shared\Mail\DTOs\OtpEmailMessageDTO;
use App\Shared\Mail\Exceptions\OtpDeliveryFailedException;
use App\Shared\Mail\Mailables\OtpCodeMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ForgotPasswordApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_validates_that_email_exists_in_system(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'not-registered@gmail.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('errors.email.0', 'البريد الإلكتروني غير مسجل في النظام.');

        $this->postJson('/api/v1/auth/forgot-password/resend', [
            'email' => 'not-registered@gmail.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('errors.email.0', 'البريد الإلكتروني غير مسجل في النظام.');

        $this->postJson('/api/v1/auth/forgot-password/verify', [
            'email' => 'not-registered@gmail.com',
            'code' => '123456',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        Mail::assertNothingSent();
    }

    public function test_full_forgot_password_otp_flow_reuses_update_password_endpoint_and_revokes_all_tokens(): void
    {
        Mail::fake();

        $department = Department::factory()->active()->create(['name' => 'قسم الموارد البشرية']);
        $user = User::factory()->create([
            'name' => 'أحمد السالم',
            'user_name' => 'ahmed_salem',
            'email' => 'ahmed.salem@gmail.com',
            'password' => 'OldPassword123',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->departments()->attach($department->id, ['is_active' => true]);

        // Existing active sessions on two devices before password reset
        $oldWebToken = $user->createToken('web', ['*'])->plainTextToken;
        $oldMobileToken = $user->createToken('mobile', ['*'])->plainTextToken;

        // 1. Request 6-digit OTP without any Bearer token (unauthenticated)
        $forgotResponse = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => '  Ahmed.Salem@Gmail.com  ',
        ]);

        $forgotResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', 'ahmed.salem@gmail.com')
            ->assertJsonPath('data.expires_in_seconds', 120)
            ->assertJsonPath('data.resend_after_seconds', 60);

        $sentCode = null;
        Mail::assertSent(OtpCodeMail::class, static function (OtpCodeMail $mail) use (&$sentCode): bool {
            $sentCode = $mail->otpMessage->code;

            return $mail->hasTo('ahmed.salem@gmail.com')
                && preg_match('/^\d{6}$/', $mail->otpMessage->code) === 1
                && $mail->otpMessage->expiresInSeconds === 120;
        });

        $this->assertNotNull($sentCode);
        $forgotResponse->assertJsonPath('data.code', $sentCode);

        // 2. Verify 6-digit OTP without any Bearer token -> receives restricted reset_token
        $verifyResponse = $this->postJson('/api/v1/auth/forgot-password/verify', [
            'email' => 'ahmed.salem@gmail.com',
            'code' => $sentCode,
        ]);

        $verifyResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in_seconds', 600);

        $resetToken = $verifyResponse->json('data.reset_token');
        $this->assertIsString($resetToken);
        $this->assertNotEmpty($resetToken);

        // OTP is single-use: re-submitting the same code fails immediately
        $this->postJson('/api/v1/auth/forgot-password/verify', [
            'email' => 'ahmed.salem@gmail.com',
            'code' => $sentCode,
        ])->assertUnprocessable()
            ->assertJsonPath('errors.code', 'OTP_INVALID');

        // 3. reset_token is strictly blocked (403) on all other protected routes
        $this->withToken($resetToken)
            ->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'PASSWORD_RESET_TOKEN_RESTRICTED');

        $this->withToken($resetToken)
            ->getJson('/api/v1/departments')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'PASSWORD_RESET_TOKEN_RESTRICTED');

        $this->withToken($resetToken)
            ->getJson('/api/v1/users')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'PASSWORD_RESET_TOKEN_RESTRICTED');

        // 4. Use the existing ready-made endpoint PATCH /api/v1/auth/me/password with reset_token
        auth()->forgetGuards();
        $updateResponse = $this->withToken($resetToken)
            ->patchJson('/api/v1/auth/me/password', [
                'new_password' => 'BrandNewPass99',
                'new_password_confirmation' => 'BrandNewPass99',
            ]);

        $updateResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $user->id);

        $this->assertTrue(Hash::check('BrandNewPass99', $user->fresh()->password));

        // 5. reset_token AND all old device sessions are immediately revoked (user logs in fresh)
        auth()->forgetGuards();
        $this->withToken($resetToken)
            ->patchJson('/api/v1/auth/me/password', [
                'new_password' => 'AnotherPass99',
                'new_password_confirmation' => 'AnotherPass99',
            ])->assertUnauthorized();

        auth()->forgetGuards();
        $this->withToken($oldWebToken)->getJson('/api/v1/auth/me')->assertUnauthorized();

        auth()->forgetGuards();
        $this->withToken($oldMobileToken)->getJson('/api/v1/auth/me')->assertUnauthorized();

        // 6. User logs in cleanly with the updated password
        auth()->forgetGuards();
        $this->withoutToken()
            ->postJson('/api/v1/auth/login', [
                'user_name' => 'ahmed.salem@gmail.com',
                'password' => 'BrandNewPass99',
            ])->assertOk()
            ->assertJsonPath('success', true);

        // Activity logs recorded for both OTP request and password change
        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'auth')
                ->where('event', 'password_reset_requested')
                ->where('subject_id', $user->id)
                ->exists()
        );

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'auth')
                ->where('event', 'password_changed')
                ->where('subject_id', $user->id)
                ->where('properties->source', 'forgot_password')
                ->exists()
        );
    }

    public function test_forgot_password_allows_reusing_old_password_if_user_remembered_it(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'remembered@gmail.com',
            'password' => 'RememberedPass123',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'remembered@gmail.com',
        ])->assertOk();

        $sentCode = null;
        Mail::assertSent(OtpCodeMail::class, static function (OtpCodeMail $mail) use (&$sentCode): bool {
            $sentCode = $mail->otpMessage->code;

            return true;
        });

        $resetToken = $this->postJson('/api/v1/auth/forgot-password/verify', [
            'email' => 'remembered@gmail.com',
            'code' => $sentCode,
        ])->assertOk()->json('data.reset_token');

        // Submitting the same old password succeeds during forgot-password reset
        $this->withToken($resetToken)
            ->patchJson('/api/v1/auth/me/password', [
                'new_password' => 'RememberedPass123',
                'new_password_confirmation' => 'RememberedPass123',
            ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertTrue(Hash::check('RememberedPass123', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_otp_expires_after_two_minutes_and_resend_enforces_cooldown_and_invalidates_old_code(): void
    {
        Mail::fake();

        User::factory()->create([
            'email' => 'timer@gmail.com',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        // 1. Send initial OTP
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'timer@gmail.com',
        ])->assertOk();

        $firstCode = null;
        Mail::assertSent(OtpCodeMail::class, static function (OtpCodeMail $mail) use (&$firstCode): bool {
            $firstCode = $mail->otpMessage->code;

            return true;
        });

        // 2. Resend before 60 seconds is blocked with 429 OTP_RESEND_COOLDOWN + Retry-After header
        $this->travel(25)->seconds();
        $cooldownResponse = $this->postJson('/api/v1/auth/forgot-password/resend', [
            'email' => 'timer@gmail.com',
        ]);

        $cooldownResponse->assertStatus(429)
            ->assertJsonPath('errors.code', 'OTP_RESEND_COOLDOWN')
            ->assertHeader('Retry-After');

        // 3. After 61 seconds total, resend succeeds and invalidates firstCode
        $this->travel(36)->seconds();
        $resendResponse = $this->postJson('/api/v1/auth/forgot-password/resend', [
            'email' => 'timer@gmail.com',
        ]);
        $resendResponse->assertOk()
            ->assertJsonPath('message', 'تم إعادة إرسال رمز التحقق إلى بريدك الإلكتروني.');

        $codes = [];
        Mail::assertSent(OtpCodeMail::class, static function (OtpCodeMail $mail) use (&$codes): bool {
            $codes[] = $mail->otpMessage->code;

            return true;
        });
        $this->assertCount(2, $codes);
        $secondCode = $codes[1];
        $resendResponse->assertJsonPath('data.code', $secondCode);

        // Hiding code via config toggle works cleanly when switching to external provider
        config(['auth.password_reset_otp.expose_code_in_response' => false]);
        $this->travel(61)->seconds();
        $hiddenCodeResponse = $this->postJson('/api/v1/auth/forgot-password/resend', [
            'email' => 'timer@gmail.com',
        ])->assertOk();
        $this->assertArrayNotHasKey('code', $hiddenCodeResponse->json('data'));
        config(['auth.password_reset_otp.expose_code_in_response' => true]);

        $codes = [];
        Mail::assertSent(OtpCodeMail::class, static function (OtpCodeMail $mail) use (&$codes): bool {
            $codes[] = $mail->otpMessage->code;

            return true;
        });
        $secondCode = $codes[2];

        if ($secondCode !== $firstCode) {
            $this->postJson('/api/v1/auth/forgot-password/verify', [
                'email' => 'timer@gmail.com',
                'code' => $firstCode,
            ])->assertUnprocessable()
                ->assertJsonPath('errors.code', 'OTP_INVALID');
        }

        // 4. Advance past 2 minutes (121 seconds) -> OTP expires (422 OTP_EXPIRED)
        $this->travel(121)->seconds();

        $this->postJson('/api/v1/auth/forgot-password/verify', [
            'email' => 'timer@gmail.com',
            'code' => $secondCode,
        ])->assertUnprocessable()
            ->assertJsonPath('errors.code', 'OTP_EXPIRED');
    }

    public function test_otp_locks_and_invalidates_after_five_wrong_attempts(): void
    {
        Mail::fake();

        User::factory()->create([
            'email' => 'attempts@gmail.com',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'attempts@gmail.com',
        ])->assertOk();

        $realCode = null;
        Mail::assertSent(OtpCodeMail::class, static function (OtpCodeMail $mail) use (&$realCode): bool {
            $realCode = $mail->otpMessage->code;

            return true;
        });

        $wrongCode = $realCode === '000000' ? '999999' : '000000';

        // Attempts 1..4 -> 422 OTP_INVALID with decreasing remaining_attempts
        for ($expectedRemaining = 4; $expectedRemaining >= 1; $expectedRemaining--) {
            $this->postJson('/api/v1/auth/forgot-password/verify', [
                'email' => 'attempts@gmail.com',
                'code' => $wrongCode,
            ])->assertUnprocessable()
                ->assertJsonPath('errors.code', 'OTP_INVALID')
                ->assertJsonPath('errors.remaining_attempts', $expectedRemaining);
        }

        // 5th wrong attempt -> 429 OTP_MAX_ATTEMPTS and deletes OTP
        $this->postJson('/api/v1/auth/forgot-password/verify', [
            'email' => 'attempts@gmail.com',
            'code' => $wrongCode,
        ])->assertStatus(429)
            ->assertJsonPath('errors.code', 'OTP_MAX_ATTEMPTS');

        // Even the real code no longer works until user requests a new OTP
        $this->postJson('/api/v1/auth/forgot-password/verify', [
            'email' => 'attempts@gmail.com',
            'code' => $realCode,
        ])->assertUnprocessable()
            ->assertJsonPath('errors.code', 'OTP_INVALID');
    }

    public function test_pluggable_otp_sender_component_can_be_swapped_to_custom_external_service(): void
    {
        User::factory()->create([
            'name' => 'مريم خالد',
            'email' => 'mariam@gmail.com',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        // 1. Bind a custom external OTP provider (simulating SendGrid/Resend/HTTP Gateway)
        $dispatchedPayloads = [];
        $this->app->bind(OtpEmailSenderInterface::class, static function () use (&$dispatchedPayloads): OtpEmailSenderInterface {
            return new class($dispatchedPayloads) implements OtpEmailSenderInterface
            {
                /**
                 * @param  list<OtpEmailMessageDTO>  $dispatched
                 */
                public function __construct(private array &$dispatched) {}

                public function send(OtpEmailMessageDTO $message): void
                {
                    $this->dispatched[] = $message;
                }
            };
        });

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'mariam@gmail.com',
        ])->assertOk();

        $this->assertCount(1, $dispatchedPayloads);
        $this->assertSame('mariam@gmail.com', $dispatchedPayloads[0]->recipientEmail);
        $this->assertSame('مريم خالد', $dispatchedPayloads[0]->recipientName);

        // Verify with code captured by custom provider
        $this->postJson('/api/v1/auth/forgot-password/verify', [
            'email' => 'mariam@gmail.com',
            'code' => $dispatchedPayloads[0]->code,
        ])->assertOk()
            ->assertJsonStructure(['data' => ['reset_token', 'token_type', 'expires_in_seconds']]);
    }

    public function test_external_otp_sender_failure_rolls_back_otp_so_user_can_retry_immediately(): void
    {
        User::factory()->create([
            'name' => 'ليلى سالم',
            'email' => 'laila@gmail.com',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $shouldFail = true;
        $dispatchedPayloads = [];
        $this->app->bind(OtpEmailSenderInterface::class, static function () use (&$shouldFail, &$dispatchedPayloads): OtpEmailSenderInterface {
            return new class($shouldFail, $dispatchedPayloads) implements OtpEmailSenderInterface
            {
                /**
                 * @param  list<OtpEmailMessageDTO>  $dispatched
                 */
                public function __construct(
                    private bool &$fail,
                    private array &$dispatched,
                ) {}

                public function send(OtpEmailMessageDTO $message): void
                {
                    if ($this->fail) {
                        throw new OtpDeliveryFailedException;
                    }

                    $this->dispatched[] = $message;
                }
            };
        });

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'laila@gmail.com',
        ])->assertStatus(503)
            ->assertJsonPath('errors.code', 'OTP_DELIVERY_FAILED');

        // Provider recovers immediately -> retry succeeds without 429 cooldown
        $shouldFail = false;
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'laila@gmail.com',
        ])->assertOk();

        $this->assertCount(1, $dispatchedPayloads);
    }

    public function test_deactivated_account_cannot_request_password_reset_while_deactivated_department_user_can(): void
    {
        Mail::fake();

        $inactiveUser = User::factory()->create([
            'email' => 'inactive@gmail.com',
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $inactiveUser->email,
        ])->assertForbidden()
            ->assertJsonPath('message', 'الحساب موقف، يرجى التواصل مع الإدارة.');

        Mail::assertNothingSent();

        $department = Department::factory()->active()->create(['name' => 'قسم المالية']);
        $deptSuspendedUser = User::factory()->create([
            'email' => 'suspended.dept@gmail.com',
            'is_active' => true,
        ]);
        $deptSuspendedUser->departments()->attach($department->id, ['is_active' => false]);

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $deptSuspendedUser->email,
        ])->assertOk();
    }

    public function test_forgot_password_otp_sends_and_rolls_back_through_resend_http_gateway(): void
    {
        config([
            'email_service.driver' => 'resend',
            'email_service.resend.api_key' => 're_test_otp_key',
            'email_service.resend.endpoint' => 'https://api.resend.com/emails',
            'email_service.from.address' => 'onboarding@resend.dev',
            'email_service.from.name' => 'مؤسسة وادي العين للتنمية الاجتماعية',
            'auth.password_reset_otp.sender_driver' => 'email_gateway',
        ]);

        User::factory()->create([
            'name' => 'عمر باوزير',
            'email' => 'omar.resend@gmail.com',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        Http::fake([
            'https://api.resend.com/emails' => Http::sequence()
                ->push(['message' => 'Temporary outage'], 500)
                ->push(['id' => 'resend_otp_99'], 200),
        ]);

        // 1. Outage triggers 503 OTP_DELIVERY_FAILED and deletes OTP so user can retry immediately
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'omar.resend@gmail.com',
        ])->assertStatus(503)
            ->assertJsonPath('errors.code', 'OTP_DELIVERY_FAILED');

        // 2. Immediate retry succeeds through Resend API with 6-digit OTP in HTML body
        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'omar.resend@gmail.com',
        ])->assertOk()
            ->assertJsonPath('data.email', 'omar.resend@gmail.com');

        Http::assertSent(static function (HttpClientRequest $request): bool {
            return $request->url() === 'https://api.resend.com/emails'
                && $request->hasHeader('Authorization', 'Bearer re_test_otp_key')
                && $request['to'] === ['omar.resend@gmail.com']
                && preg_match('/\b\d{6}\b/', (string) $request['html']) === 1;
        });
    }
}
