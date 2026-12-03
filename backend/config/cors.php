<?php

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

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'login', 'logout', 'register', 'forgot-password', 'reset-password', 'user/*', 'user', 'two-factor-challenge', 'email/verify/*', 'auth/google/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_filter(explode(',', env('CORS_ALLOWED_ORIGINS', env('FRONTEND_URL', 'http://localhost:5173')))),

    // Any local port, only on a developer's computer. On the live site only the addresses above may call the API.
    'allowed_origins_patterns' => in_array(env('APP_ENV'), ['local', 'testing'], true)
        ? ['#^http://(localhost|127\.0\.0\.1):[0-9]+$#']
        : [],

    'allowed_headers' => ['*'],

    // Lets the app read how long to wait after a 429 ("Too many requests").
    'exposed_headers' => ['Retry-After'],

    'max_age' => 0,

    'supports_credentials' => true,

];
