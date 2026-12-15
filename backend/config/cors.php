<?php

$origins = env('CORS_ALLOWED_ORIGINS');

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // Production: set CORS_ALLOWED_ORIGINS to the Vercel origin(s), comma-separated.
    // Local/dev default remains permissive for Flutter web / tooling.
    'allowed_origins' => $origins
        ? array_values(array_filter(array_map('trim', explode(',', $origins))))
        : ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => filter_var(env('CORS_SUPPORTS_CREDENTIALS', false), FILTER_VALIDATE_BOOL),

];
