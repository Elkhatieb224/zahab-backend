<?php

return [
    'project_id' => env('FIREBASE_PROJECT_ID'),

    'database_url' => env('FIREBASE_DATABASE_URL'),

    /*
     * Path to the service account JSON (absolute, or relative to the backend root).
     * Firebase features stay off until this file exists.
     */
    'credentials' => env('FIREBASE_CREDENTIALS'),

    'timeout_seconds' => (int) env('FIREBASE_TIMEOUT_SECONDS', 5),

    'android_channel_id' => 'zahab_orders',
];
