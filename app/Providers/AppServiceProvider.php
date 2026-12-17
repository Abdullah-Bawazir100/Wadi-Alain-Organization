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
        $perUserOrIp = static function (string $configKey, int $default, int $min = 1): \Closure {
            return static function (Request $request) use ($configKey, $default, $min): Limit {
                $maxAttempts = max($min, (int) config($configKey, $default));

                return Limit::perMinute($maxAttempts)->by((string) ($request->user()?->id ?? $request->ip()));
            };
        };

        $perShareTokenAndIp = static function (string $configKey, int $default, int $min = 1): \Closure {
            return static function (Request $request) use ($configKey, $default, $min): Limit {
                $maxAttempts = max($min, (int) config($configKey, $default));
                $token = (string) $request->route('token', '');
                $tokenFingerprint = $token !== '' ? hash('sha256', $token) : 'unknown';

                return Limit::perMinute($maxAttempts)->by("{$tokenFingerprint}|{$request->ip()}");
            };
        };

        RateLimiter::for('api', $perUserOrIp('rate_limits.api', 120));
        RateLimiter::for('auth-password', $perUserOrIp('rate_limits.auth_password', 10));
        RateLimiter::for('uploads', $perUserOrIp('rate_limits.uploads', 30));
        RateLimiter::for('ai-chat', $perUserOrIp('ai.assistant.rate_limit_per_minute', 20));

        RateLimiter::for('auth-otp', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('rate_limits.auth_otp', 10));
            $email = strtolower(trim((string) $request->input('email', '')));
            $identifier = $email !== '' ? "{$email}|{$request->ip()}" : (string) $request->ip();

            return Limit::perMinute($maxAttempts)->by($identifier);
        });

        RateLimiter::for('public-shares', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('rate_limits.public_shares', 60));

            return Limit::perMinute($maxAttempts)->by((string) $request->ip());
        });

        RateLimiter::for('public-share-password', $perShareTokenAndIp('rate_limits.public_share_password', 5));
        RateLimiter::for('public-share-live', $perShareTokenAndIp('rate_limits.public_share_live', 180, 60));
    }
}
