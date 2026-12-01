<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title data-inertia>{{ config('app.name', 'Laravel') }}</title>

        <!-- Apply the saved theme before paint so dark mode does not flash white. -->
        <script>
            (() => {
                try {
                    const stored = localStorage.getItem('vueuse-color-scheme');
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                    if (stored === 'dark' || ((stored === 'auto' || stored === null) && prefersDark)) {
                        document.documentElement.classList.add('dark');
                    }
                } catch (error) {
                    // Storage can be unavailable in private modes; light is the safe default.
                }
            })();
        </script>

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
