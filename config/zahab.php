<?php

return [
    'otp_ttl' => (int) env('OTP_TTL_SECONDS', 300),
    'otp_length' => 4,
    'offer_window_minutes' => (int) env('OFFER_WINDOW_MINUTES', 15),
    'timezone' => env('ZAHAB_BUSINESS_TIMEZONE', 'Asia/Riyadh'),
    'mobile_token_days' => (int) env('MOBILE_TOKEN_DAYS', 30),
    'location_min_interval_seconds' => (int) env('LOCATION_MIN_INTERVAL_SECONDS', 5),
    'location_max_age_seconds' => (int) env('LOCATION_MAX_AGE_SECONDS', 120),
    'delivery_code_ttl_minutes' => (int) env('DELIVERY_CODE_TTL_MINUTES', 1440),
    'delivery_code_max_attempts' => (int) env('DELIVERY_CODE_MAX_ATTEMPTS', 5),
];
