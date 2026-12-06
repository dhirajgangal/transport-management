<?php

/*
| CORS: only the Super Admin origin(s) may call the API from a browser. The mobile app is
| native and does not use CORS. CORS_ALLOWED_ORIGINS is a comma-separated list; when unset
| it falls back to SUPER_ADMIN_URL. Never "*" (credentials are sent with the session cookie).
*/
$origins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', (string) env('SUPER_ADMIN_URL', 'http://localhost:5173')))
)));

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => $origins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With', 'X-XSRF-TOKEN', 'X-Company-Id', 'X-Sync-Device-Id', 'Idempotency-Key', 'Accept-Language'],
    'exposed_headers' => ['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'Retry-After'],
    'max_age' => 600,
    'supports_credentials' => true,
];
