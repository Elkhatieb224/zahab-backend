<?php

return [
    'otp_ttl' => (int) env('OTP_TTL_SECONDS', 300),
    'offer_window_minutes' => (int) env('OFFER_WINDOW_MINUTES', 15),
    'timezone' => env('ZAHAB_BUSINESS_TIMEZONE', 'Asia/Riyadh'),
];
