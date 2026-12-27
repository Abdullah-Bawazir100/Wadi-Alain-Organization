<?php

$configuredOrigins = env('CORS_ALLOWED_ORIGINS', '');
$allowedOrigins = array_values(array_filter(
    array_map('trim', explode(',', (string) $configuredOrigins)),
    static fn (string $origin): bool => $origin !== ''
));

if ($allowedOrigins === [] && in_array((string) env('APP_ENV', 'production'), ['local', 'testing'], true)) {
    $allowedOrigins = [
        'http://localhost:5173',
        'http://127.0.0.1:5173',
    ];
}

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'],

    'max_age' => 3600,

    'supports_credentials' => (bool) env('CORS_SUPPORTS_CREDENTIALS', false),

];
