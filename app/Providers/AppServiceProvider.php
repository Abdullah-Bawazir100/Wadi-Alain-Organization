<?php

namespace App\Providers;

use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use App\Shared\Cache\Services\SpatieResponseCacheInvalidator;
use App\Shared\Mail\Contracts\EmailGatewayInterface;
use App\Shared\Mail\Contracts\OtpEmailSenderInterface;
use App\Shared\Mail\Contracts\UserCredentialsEmailSenderInterface;
use App\Shared\Mail\Gateways\ResendEmailGateway;
use App\Shared\Mail\Services\GatewayOtpEmailSender;
use App\Shared\Mail\Services\GatewayUserCredentialsEmailSender;
use App\Shared\Storage\Contracts\FileStorageInterface;
use App\Shared\Storage\Services\LaravelFileStorage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            ResponseCacheInvalidatorInterface::class,
            SpatieResponseCacheInvalidator::class
        );

        $this->app->bind(
            FileStorageInterface::class,
            LaravelFileStorage::class
        );

        $this->app->bind(EmailGatewayInterface::class, static function (Application $app): EmailGatewayInterface {
            $driver = (string) config('email_service.driver', 'resend');
            /** @var array<string, class-string<EmailGatewayInterface>> $drivers */
            $drivers = (array) config('email_service.drivers', []);
            $concrete = $drivers[$driver] ?? (class_exists($driver) ? $driver : ResendEmailGateway::class);

            /** @var EmailGatewayInterface $gateway */
            $gateway = $app->make($concrete);

            return $gateway;
        });

        $this->app->bind(
            UserCredentialsEmailSenderInterface::class,
            GatewayUserCredentialsEmailSender::class
        );

        $this->app->bind(OtpEmailSenderInterface::class, static function (Application $app): OtpEmailSenderInterface {
            $driver = (string) config('auth.password_reset_otp.sender_driver', 'email_gateway');
            /** @var array<string, class-string<OtpEmailSenderInterface>> $drivers */
            $drivers = (array) config('auth.password_reset_otp.sender_drivers', []);
            $concrete = $drivers[$driver] ?? (class_exists($driver) ? $driver : GatewayOtpEmailSender::class);

            /** @var OtpEmailSenderInterface $sender */
            $sender = $app->make($concrete);

            return $sender;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) env('API_RATE_LIMIT_PER_MINUTE', 120));

            return Limit::perMinute($maxAttempts)->by((string) ($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('auth-password', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) env('AUTH_PASSWORD_RATE_LIMIT_PER_MINUTE', 10));

            return Limit::perMinute($maxAttempts)->by((string) ($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('auth-otp', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) env('AUTH_OTP_RATE_LIMIT_PER_MINUTE', 10));
            $email = strtolower(trim((string) $request->input('email', '')));
            $identifier = $email !== '' ? "{$email}|{$request->ip()}" : (string) $request->ip();

            return Limit::perMinute($maxAttempts)->by($identifier);
        });

        RateLimiter::for('uploads', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) env('UPLOAD_RATE_LIMIT_PER_MINUTE', 30));

            return Limit::perMinute($maxAttempts)->by((string) ($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('public-shares', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) env('PUBLIC_SHARE_RATE_LIMIT_PER_MINUTE', 60));

            return Limit::perMinute($maxAttempts)->by((string) $request->ip());
        });

        RateLimiter::for('public-share-password', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) env('PUBLIC_SHARE_PASSWORD_RATE_LIMIT_PER_MINUTE', 5));
            $token = (string) $request->route('token', '');
            $tokenFingerprint = $token !== '' ? hash('sha256', $token) : 'unknown';

            return Limit::perMinute($maxAttempts)->by("{$tokenFingerprint}|{$request->ip()}");
        });

        RateLimiter::for('public-share-live', static function (Request $request): Limit {
            $maxAttempts = max(60, (int) env('PUBLIC_SHARE_LIVE_RATE_LIMIT_PER_MINUTE', 180));
            $token = (string) $request->route('token', '');
            $tokenFingerprint = $token !== '' ? hash('sha256', $token) : 'unknown';

            return Limit::perMinute($maxAttempts)->by("{$tokenFingerprint}|{$request->ip()}");
        });
    }
}
