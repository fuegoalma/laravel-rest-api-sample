<?php

return [
    // secret must be >= 32 chars (enforced by JwtService); TTL in seconds
    'secret' => env('JWT_SECRET', ''),
    'ttl' => (int) env('JWT_TTL', 3600),
    // refresh-token lifetime in seconds (default 30 days)
    'refresh_ttl' => (int) env('JWT_REFRESH_TTL', 2592000),
];
