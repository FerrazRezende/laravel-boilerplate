<?php

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

return [
    /*
    | Only the guard that backs the web login is consulted. Every request to
    | /api/v1 carries a personal access token instead of a session cookie, so
    | there are no stateful domains.
    */
    'stateful' => [],

    'guard' => ['web'],

    // Minutes a token stays valid after it is issued; null never expires.
    'expiration' => env('SANCTUM_EXPIRATION', 43200),

    'token_prefix' => '',

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],
];
