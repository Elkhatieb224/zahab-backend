<?php

return [
    'otp' => [
        // Both apps draw four boxes, so this is not an environment value.
        'length' => 4,
        'ttl_seconds' => (int) env('OTP_TTL_SECONDS', 300),
        // Must contain :code. Up to 70 Arabic characters fit in one SMS.
        'message' => env('OTP_MESSAGE', 'زهاب: رمز التحقق :code. لا تشاركه مع أحد.'),
        // Time between two sends for the same number and purpose.
        'resend_seconds' => (int) env('OTP_RESEND_SECONDS', 45),
        // Wrong tries allowed on one code.
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        // Limits below count within this window.
        'window_seconds' => (int) env('OTP_WINDOW_SECONDS', 3600),
        'max_sends_per_phone' => (int) env('OTP_MAX_SENDS_PER_PHONE', 5),
        // Mobile carriers put many people behind one address.
        'max_sends_per_ip' => (int) env('OTP_MAX_SENDS_PER_IP', 50),
        // Wrong tries across all codes of a number, so a resend does not reset them.
        'max_failures_per_phone' => (int) env('OTP_MAX_FAILURES_PER_PHONE', 10),
        // How long a verified number may finish registration or a password reset.
        'token_ttl_minutes' => (int) env('OTP_TOKEN_TTL_MINUTES', 15),
    ],
    // Set when a reverse proxy is in front of PHP, or every visitor shares one IP limit.
    'trusted_proxies' => env('TRUSTED_PROXIES'),
    'timezone' => env('ZAHAB_BUSINESS_TIMEZONE', 'Asia/Riyadh'),
    'mobile_token_days' => (int) env('MOBILE_TOKEN_DAYS', 30),
    'location_max_age_seconds' => (int) env('LOCATION_MAX_AGE_SECONDS', 120),
    'delivery_code_ttl_minutes' => (int) env('DELIVERY_CODE_TTL_MINUTES', 1440),
    'delivery_code_max_attempts' => (int) env('DELIVERY_CODE_MAX_ATTEMPTS', 5),
    // A paid order may be completed without the code after this wait.
    'delivery_code_skip_after_minutes' => (int) env('DELIVERY_CODE_SKIP_AFTER_MINUTES', 5),
];
