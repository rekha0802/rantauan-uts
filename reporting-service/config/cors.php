<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'OPTIONS'],
    'allowed_origins' => [
        env('FRONTEND_ORIGIN', 'http://localhost:8000'),
        env('SWAGGER_ORIGIN', 'http://localhost:8082'),
    ],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type'],
    'exposed_headers' => [],
    'max_age' => 600,
    'supports_credentials' => false,
];
