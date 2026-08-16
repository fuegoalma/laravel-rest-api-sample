<?php

return [
    'version' => '1.0.0',
    'base_url' => env('BASE_URL', 'http://localhost'),
    // demo-data seeder password (also used by tests to log in as seeded users)
    'default_password' => env('DEFAULT_PASSWORD', ''),

    // brute-force protection on the auth endpoints: allowed attempts per IP
    // within the window (seconds), independently per action
    'login_rate_limit_attempts' => (int) env('LOGIN_RATE_LIMIT_ATTEMPTS', 5),
    'login_rate_limit_window' => (int) env('LOGIN_RATE_LIMIT_WINDOW', 60),

    // Upload encoding: uploads are scaled to fit this box (aspect ratio
    // preserved, never upscaled) and re-encoded at this quality. These are a
    // published API contract — see the photo upload description in
    // resources/openapi/openapi.yaml — so they are literals rather than env()
    // defaults, and ImagickWebpEncoder declares none of its own: these three
    // keys are the single source of truth.
    'photo_max_width' => 500,
    'photo_max_height' => 500,
    'photo_quality' => 80,
];
