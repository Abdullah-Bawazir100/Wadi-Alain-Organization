<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public Share Frontend & Temporary Blade Preview Settings
    |--------------------------------------------------------------------------
    */

    'frontend_url' => env('FRONTEND_URL', env('APP_URL', 'http://localhost')),

    'public_path_prefix' => trim((string) env('SHARE_PUBLIC_PATH_PREFIX', 'share'), '/'),

    'web_preview_enabled' => (bool) env('SHARE_WEB_PREVIEW_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Default Sharing Policies (Overridable via System Settings)
    |--------------------------------------------------------------------------
    */

    'default_duration_hours' => max(1, (int) env('SHARE_DEFAULT_DURATION_HOURS', 24)),

    'allowed_durations_hours' => [24, 48, 168],

    'download_url_ttl_minutes' => max(1, (int) env('SHARE_DOWNLOAD_URL_TTL_MINUTES', 10)),

    'allow_password_protection' => (bool) env('SHARE_ALLOW_PASSWORD_PROTECTION', true),

    'allow_download' => (bool) env('SHARE_ALLOW_DOWNLOAD', true),

    'allow_never_expires' => (bool) env('SHARE_ALLOW_NEVER_EXPIRES', true),

    'unlock_token_ttl_minutes' => max(5, (int) env('SHARE_UNLOCK_TOKEN_TTL_MINUTES', 60)),

    /*
    |--------------------------------------------------------------------------
    | Institutional Branding Defaults (Overridable via System Settings)
    |--------------------------------------------------------------------------
    */

    'organization_name' => env('ORGANIZATION_NAME', 'مؤسسة وادي العين للتنمية الاجتماعية'),

    'organization_name_en' => env('ORGANIZATION_NAME_EN', 'WADI AL AIN SOCIAL DEVELOPMENT ORG. (WASDO)'),

    'organization_logo_url' => env('ORGANIZATION_LOGO_URL', '/images/organization-logo.jpg'),

    'portal_title' => env('SHARE_PORTAL_TITLE', 'بوابة مشاركة الملفات الآمنة'),

    'portal_title_en' => env('SHARE_PORTAL_TITLE_EN', 'Secure File Sharing Portal'),

    'brand_colors' => [
        'primary' => '#020066',
        'secondary' => '#cd9933',
    ],

];
