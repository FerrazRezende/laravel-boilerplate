<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Pennant\Feature;
use Modules\FeatureFlags\Services\FeatureFlagService;

class EnsureFeatureIsEnabled
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $feature): mixed
    {
        if (! $this->isActive($request, $feature)) {
            if ($request->wantsJson()) {
                return new JsonResponse([
                    'error' => 'feature_disabled',
                    'message' => __('This feature is not available for your account'),
                ], Response::HTTP_NOT_FOUND);
            }

            abort(Response::HTTP_NOT_FOUND);
        }

        return $next($request);
    }

    // Pennant scopes flags to the signed-in user, so a visitor needs its own rule.
    private function isActive(Request $request, string $feature): bool
    {
        if ($request->user()) {
            return Feature::active($feature);
        }

        return app(FeatureFlagService::class)->resolveForGuest($feature);
    }
}
