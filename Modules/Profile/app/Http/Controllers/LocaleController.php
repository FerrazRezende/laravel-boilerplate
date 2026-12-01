<?php

declare(strict_types=1);

namespace Modules\Profile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Modules\Profile\Http\Requests\UpdateLocaleRequest;

class LocaleController extends Controller
{
    /**
     * Update the user's locale preference.
     */
    public function update(UpdateLocaleRequest $request): RedirectResponse|JsonResponse
    {
        $locale = $request->validated('locale');
        $request->user()->update(['locale' => $locale]);
        $request->session()->put('locale', $locale);

        if ($request->expectsJson()) {
            return response()->json(['locale' => $locale]);
        }

        return redirect()
            ->back()
            ->with('toast', [
                'type' => 'success',
                'message' => __('Language updated successfully'),
            ]);
    }
}
