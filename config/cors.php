<?php

$isProduction = env('APP_ENV', 'production') === 'production';

$allowedOrigins = [];
$rawCorsOrigins = explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''));

foreach ($rawCorsOrigins as $origin) {
    $normalized = rtrim(trim($origin), '/');
    if ($normalized === '') {
        continue;
    }
    if ($isProduction && $normalized === '*') {
        continue;
    }
    if (!in_array($normalized, $allowedOrigins, true)) {
        $allowedOrigins[] = $normalized;
    }
}

if (empty($allowedOrigins)) {
    $fallbackFrontend = rtrim(trim((string) env('FRONTEND_URL', 'https://camera-manhtien.vercel.app')), '/');
    if ($fallbackFrontend !== '' && (!$isProduction || $fallbackFrontend !== '*')) {
        $allowedOrigins[] = $fallbackFrontend;
    } else {
        $allowedOrigins[] = 'https://camera-manhtien.vercel.app';
    }

    if (!$isProduction) {
        foreach ([
            'http://localhost:5173',
            'http://127.0.0.1:5173',
            'http://localhost:8000',
            'http://127.0.0.1:8000',
        ] as $localOrigin) {
            if (!in_array($localOrigin, $allowedOrigins, true)) {
                $allowedOrigins[] = $localOrigin;
            }
        }
    }
}

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'user/*', 'admin/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
