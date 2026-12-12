<?php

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
    | Supported out-of-the-box: "resend", "laravel_mail"
    |
    */

    'driver' => (string) env('EMAIL_SERVICE_DRIVER', 'resend'),

    'drivers' => [
        'resend' => ResendEmailGateway::class,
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
    | Resend HTTP API Configuration
    |--------------------------------------------------------------------------
    */

    'resend' => [
        'api_key' => env('RESEND_API_KEY', env('SERVICES_RESEND_KEY')),
        'endpoint' => env('RESEND_API_ENDPOINT', 'https://api.resend.com/emails'),
        'timeout_seconds' => max(3, (int) env('RESEND_TIMEOUT_SECONDS', 10)),
    ],

];
