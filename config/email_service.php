<?php

use App\Shared\Mail\Gateways\GmailSmtpEmailGateway;
use App\Shared\Mail\Gateways\LaravelMailEmailGateway;
use App\Shared\Mail\Gateways\ResendEmailGateway;

return [

    /*
    |--------------------------------------------------------------------------
    | Active Email Service Driver
    |--------------------------------------------------------------------------
    |
    | Controls the independent email gateway driver used across the system.
    | Switching email providers later only requires changing EMAIL_SERVICE_DRIVER
    | or adding a new driver implementing EmailGatewayInterface below.
    |
    | Supported out-of-the-box: "resend", "gmail_smtp", "laravel_mail"
    |
    */

    'driver' => (string) env('EMAIL_SERVICE_DRIVER', 'resend'),

    'drivers' => [
        'resend' => ResendEmailGateway::class,
        'gmail_smtp' => GmailSmtpEmailGateway::class,
        'laravel_mail' => LaravelMailEmailGateway::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Global Sender Identity
    |--------------------------------------------------------------------------
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'onboarding@resend.dev'),
        'name' => env('MAIL_FROM_NAME', 'مؤسسة وادي العين للتنمية الاجتماعية'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Gmail SMTP Configuration (Isolated from Resend)
    |--------------------------------------------------------------------------
    */

    'gmail_smtp' => [
        'mailer' => (string) env('GMAIL_SMTP_MAILER', 'gmail_smtp'),
        'from' => [
            'address' => env('GMAIL_SMTP_FROM_ADDRESS', env('GMAIL_SMTP_USERNAME')),
            'name' => env('GMAIL_SMTP_FROM_NAME', env('MAIL_FROM_NAME', 'مؤسسة وادي العين للتنمية الاجتماعية')),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resend HTTP API Configuration
    |--------------------------------------------------------------------------
    */

    'resend' => [
        'api_key' => env('RESEND_API_KEY', env('SERVICES_RESEND_KEY')),
        'endpoint' => env('RESEND_API_ENDPOINT', 'https://api.resend.com/emails'),
        'timeout_seconds' => max(3, (int) env('RESEND_TIMEOUT_SECONDS', 10)),
    ],

];
