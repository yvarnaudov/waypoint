<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <title inertia>{{ config('app.name') }}</title>
        <meta name="theme-color" content="#0a0e12">
        <link rel="icon" href="/favicon.ico" sizes="48x48">
        <link rel="icon" href="/icon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @if (file_exists(public_path('build/manifest.webmanifest')))
            <link rel="manifest" href="/manifest.webmanifest">
        @endif

        {{-- Apply the saved/OS theme before first paint so there is no dark-to-light flash. --}}
        <script>
            (function () {
                var t = null;
                try { t = localStorage.getItem('theme'); } catch (e) {}
                if (t !== 'dark' && t !== 'light') {
                    t = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
                }
                document.documentElement.dataset.theme = t;
            })();
        </script>

        {{-- Self-hosted fonts (built by the Vite fonts plugin): preload links and @font-face rules. --}}
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="antialiased">
        @inertia
    </body>
</html>
