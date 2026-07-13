<?php

return [

    // The API is served without an `/api` prefix (bootstrap/app.php sets
    // apiPrefix: ''), matching the original Yii2 route shape — so CORS must
    // apply to every path, not just `api/*`. Mirrors the Yii2 corsFilter that
    // was attached to every REST controller.
    'paths' => ['*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 86400,

    'supports_credentials' => false,

];
