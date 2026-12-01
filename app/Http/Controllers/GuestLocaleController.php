<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GuestLocaleController extends Controller
{
    /**
     * Set the application locale via session (for guests).
     */
    public function set(Request $request): RedirectResponse|JsonResponse
    {
        $locale = $request->input('locale');

        // Validate locale
        if (! in_array($locale, ['pt', 'en', 'es'])) {
            $locale = 'pt';
        }

        // Store in session
        session()->put('locale', $locale);

        if ($request->expectsJson()) {
            return response()->json(['locale' => $locale]);
        }

        return redirect()->back();
    }
}
