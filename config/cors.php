<?php

return [
    // Only the token API is meant to be called from another origin.
    'paths' => ['api/v1/*'],

    'allowed_methods' => ['*'],

    // A packaged app calls from its webview's origin, which differs per shell:
    // these are Tauri's. List the origin of whatever shell you build with.
    'allowed_origins' => array_filter(explode(',', (string) env(
        'CORS_ALLOWED_ORIGINS',
        'tauri://localhost,http://tauri.localhost,https://tauri.localhost',
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // Authentication is a Bearer header, never a cookie.
    'supports_credentials' => false,
];
