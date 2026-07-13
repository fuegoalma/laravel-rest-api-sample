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
];
