<?php

declare(strict_types=1);

namespace Modules\Presence\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Presence\Services\UserActivityService;
use Symfony\Component\HttpFoundation\Response;

final class TrackUserPresence
{
    public function __construct(
        private readonly UserActivityService $activityService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // While an admin impersonates someone, the pages are the admin's
        // browsing, not the user's. The session key is the one
        // Permissions' ImpersonateController sets.
        if (! Auth::check() || ($request->hasSession() && $request->session()->has('impersonating_id'))) {
            return $next($request);
        }

        // Inertia partial reloads (the jobs screen polls for queue depth every
        // few seconds) are refreshes of a page already recorded, not visits.
        if ($request->header('X-Inertia-Partial-Data') !== null) {
            return $next($request);
        }

        // Route names are stable and carry no record ids; a raw path would
        // keep customer identifiers in the activity log for 90 days.
        $path = $request->route()?->getName() ?? $request->path();

        $this->activityService->logPageView(Auth::user(), $path);

        return $next($request);
    }
}
