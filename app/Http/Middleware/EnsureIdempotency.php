<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * A client that retries a write after a dropped connection sends the same
 * `Idempotency-Key`; the second request gets the first one's answer instead of
 * running again. Without the header the request is simply not protected.
 */
class EnsureIdempotency
{
    private const TTL_SECONDS = 86400;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if ($key === null || $key === '') {
            return $next($request);
        }

        $cacheKey = 'idempotency:'.($request->user()?->getAuthIdentifier() ?? 'guest').':'.sha1($request->method().$request->path().$key);

        // The lock makes two simultaneous retries wait for the first instead of both running.
        return Cache::lock("{$cacheKey}:lock", 10)->block(5, function () use ($cacheKey, $request, $next): Response {
            $stored = Cache::get($cacheKey);

            if ($stored !== null) {
                return response($stored['body'], $stored['status'], $stored['headers'])->header('Idempotency-Replayed', 'true');
            }

            $response = $next($request);

            // A server error says nothing about what the retry would do, so it is not remembered.
            if ($response->getStatusCode() < 500) {
                Cache::put($cacheKey, [
                    'status' => $response->getStatusCode(),
                    'body' => $response->getContent(),
                    'headers' => ['Content-Type' => $response->headers->get('Content-Type')],
                ], self::TTL_SECONDS);
            }

            return $response;
        });
    }
}
