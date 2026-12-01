<?php

declare(strict_types=1);

namespace Modules\Permissions\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Models\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deleted impersonation target leaves the session pointing at a user that no
 * longer exists, which every page then tries to read. End the impersonation and
 * hand the session back to the admin instead of failing.
 */
class EndStaleImpersonation
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $request->session()->has('impersonating_id')) {
            return $next($request);
        }

        $targetId = $request->session()->get('impersonating_id');

        if (User::query()->whereKey($targetId)->exists()) {
            return $next($request);
        }

        $originalId = $request->session()->get('original_user_id');
        $request->session()->forget(['impersonating_id', 'original_user_id']);

        $original = $originalId ? User::query()->find($originalId) : null;

        if ($original === null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        Auth::login($original);
        $request->session()->regenerate();

        return $next($request);
    }
}
