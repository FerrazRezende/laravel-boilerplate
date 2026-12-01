<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Nwidart\Modules\Facades\Module;
use Symfony\Component\HttpFoundation\Response;

class ShareTranslationsMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = App::getLocale();

        // A once prop is sent on the first page and omitted from later
        // navigations; keying it by locale makes a language change fetch the
        // new dictionary while ordinary navigation pays nothing for it.
        Inertia::share(
            'translations',
            Inertia::once(fn () => $this->mergedTranslations($locale))->as("translations:{$locale}"),
        );
        Inertia::share('locale', $locale);
        Inertia::share('locales', config('app.supported_locales', ['en']));

        return $next($request);
    }

    /**
     * Every module owns its own lang/{locale}.json (see AGENTS.md's Modules
     * section), and Laravel's own translator merges those transparently for
     * __()/trans() — but this middleware hands the frontend a raw JSON blob
     * directly, bypassing the translator entirely, so it has to replicate
     * that merge itself: root lang/ first, each enabled module's lang/ after.
     *
     * @return array<string, string>
     */
    private function mergedTranslations(string $locale): array
    {
        $files = [lang_path("{$locale}.json")];

        foreach (Module::allEnabled() as $module) {
            $files[] = $module->getPath().'/lang/'.$locale.'.json';
        }

        // The fingerprint makes a language file edit invalidate its cached
        // dictionary without needing a deploy-time cache clear.
        $fingerprint = md5(implode('|', array_map(
            fn (string $file) => is_file($file) ? $file.':'.filemtime($file).':'.filesize($file) : $file,
            $files,
        )));

        return Cache::remember(
            "inertia.translations.{$locale}.{$fingerprint}",
            now()->addHour(),
            function () use ($files): array {
                $translations = [];

                foreach ($files as $file) {
                    if (is_file($file)) {
                        $translations = array_merge(
                            $translations,
                            json_decode(file_get_contents($file), true) ?? [],
                        );
                    }
                }

                return $translations;
            },
        );
    }
}
