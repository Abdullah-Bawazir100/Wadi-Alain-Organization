<?php

use App\Models\User;
use App\Shared\Mail\Services\GatewayOtpEmailSender;
use App\Shared\Mail\Services\LaravelMailOtpEmailSender;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
        'sanctum' => [
            'driver' => 'sanctum',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    'password_min_length' => (int) env('AUTH_PASSWORD_MIN_LENGTH', 8),

    'login_lockout' => [
        'max_attempts' => (int) env('AUTH_LOGIN_MAX_ATTEMPTS', 5),
        'decay_minutes' => (int) env('AUTH_LOGIN_LOCKOUT_MINUTES', 15),
    ],

    'password_reset_otp' => [
        'sender_driver' => (string) env('AUTH_OTP_SENDER_DRIVER', 'email_gateway'),
        'sender_drivers' => [
            'email_gateway' => GatewayOtpEmailSender::class,
            'laravel_mail' => LaravelMailOtpEmailSender::class,
        ],
        'expose_code_in_response' => (bool) env('AUTH_OTP_EXPOSE_CODE', true),
        'expires_seconds' => (int) env('AUTH_OTP_EXPIRES_SECONDS', 120),
        'resend_cooldown_seconds' => (int) env('AUTH_OTP_RESEND_COOLDOWN_SECONDS', 60),
        'max_attempts' => (int) env('AUTH_OTP_MAX_ATTEMPTS', 5),
        'reset_token_ttl_minutes' => (int) env('AUTH_RESET_TOKEN_TTL_MINUTES', 10),
    ],

    'email_validation' => [
        'check_dns' => (bool) env('AUTH_EMAIL_CHECK_DNS', true),
        'blocked_domains' => [
            '10minutemail.com',
            '10minutemail.net',
            'burnermail.io',
            'crazymailing.com',
            'discard.email',
            'dispostable.com',
            'dropmail.me',
            'emailondeck.com',
            'fakeinbox.com',
            'getairmail.com',
            'getnada.com',
            'guerrillamail.com',
            'guerrillamail.net',
            'guerrillamail.org',
            'guerrillamailblock.com',
            'harakirimail.com',
            'inboxbear.com',
            'maildrop.cc',
            'mailinator.com',
            'mailnesia.com',
            'mintemail.com',
            'mohmal.com',
            'mohmal.im',
            'mohmal.in',
            'mytemp.email',
            'sharklasers.com',
            'spamgourmet.com',
            'temp-mail.io',
            'temp-mail.org',
            'tempail.com',
            'tempinbox.com',
            'tempmail.com',
            'throwawaymail.com',
            'trashmail.com',
            'yopmail.com',
            'yopmail.fr',
            'yopmail.net',
        ],
    ],

];
