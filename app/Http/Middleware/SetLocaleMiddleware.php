<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocaleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $supported = config('app.supported_locales', ['en']);
        $locale = null;

        // Session wins over users.locale on purpose: someone who picks a
        // language on the login page must keep it after signing in, even if
        // their account has an older preference stored.
        if ($request->hasSession() && $request->session()->has('locale')) {
            $sessionLocale = $request->session()->get('locale');
            if (in_array($sessionLocale, $supported, true)) {
                $locale = $sessionLocale;
            }
        }

        if ($locale === null && $request->user()?->locale) {
            $locale = $request->user()->locale;
        }

        if ($locale === null && $request->hasCookie('locale')) {
            $cookieLocale = $request->cookie('locale');
            if (in_array($cookieLocale, $supported, true)) {
                $locale = $cookieLocale;
            }
        }

        if ($locale === null) {
            $locale = config('app.locale', 'en');
        }

        if (! in_array($locale, $supported, true)) {
            $locale = config('app.fallback_locale', 'en');
        }

        App::setLocale($locale);

        return $next($request);
    }
}
