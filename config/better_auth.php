<?php

return [
    'url' => env('BETTER_AUTH_INTERNAL_URL', 'http://127.0.0.1:3031'),
    // Sent as X-Kpi-Internal; the auth service answers nothing without it (services/auth/server.mjs).
    'secret_ready' => strlen((string) env('BETTER_AUTH_SECRET', '')) >= 32,
    'internal_key' => hash_hmac('sha256', 'kpi-internal', (string) env('BETTER_AUTH_SECRET', '')),
    'origin' => env('APP_URL', 'http://127.0.0.1:8000'),
    'cookie' => str_starts_with(env('APP_URL', ''), 'https://') ? '__Secure-kpi_session' : 'kpi_session',
    'remember_cookie' => str_starts_with(env('APP_URL', ''), 'https://') ? '__Secure-kpi_dont_remember' : 'kpi_dont_remember',
];
