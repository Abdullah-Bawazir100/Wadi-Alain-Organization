<?php

return [
    'api' => (int) env('API_RATE_LIMIT_PER_MINUTE', 120),
    'auth_password' => (int) env('AUTH_PASSWORD_RATE_LIMIT_PER_MINUTE', 10),
    'auth_otp' => (int) env('AUTH_OTP_RATE_LIMIT_PER_MINUTE', 10),
    'uploads' => (int) env('UPLOAD_RATE_LIMIT_PER_MINUTE', 30),
    'public_shares' => (int) env('PUBLIC_SHARE_RATE_LIMIT_PER_MINUTE', 60),
    'public_share_password' => (int) env('PUBLIC_SHARE_PASSWORD_RATE_LIMIT_PER_MINUTE', 5),
    'public_share_live' => (int) env('PUBLIC_SHARE_LIVE_RATE_LIMIT_PER_MINUTE', 180),
];
