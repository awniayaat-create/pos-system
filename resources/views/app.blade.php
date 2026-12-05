@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ config("pos.locales.$locale.dir", 'ltr') }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Theme applied before first paint so there is no flash; kept in sync with useTheme.js. --}}
        <script>
            (function () {
                var t = localStorage.getItem('theme');
                var dark = t === 'dark' || (t !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
            })();
        </script>

        <title inertia>{{ \App\Models\Setting::get('company.name', config('app.name')) }}</title>
        <meta name="app-name" content="{{ \App\Models\Setting::get('company.name', config('app.name')) }}">
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">

        @routes
        @vite(['resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
